/**
 * "Translate here" for text a reporter wrote (the report description and their
 * messages) on the staff case page, through <x-staff.translatable-text>.
 *
 * Uses Chrome's built-in, documented Translator and Language Detector APIs
 * (Chrome 138+ on desktop), which translate on the device: the text is not
 * sent to PitoVault or to any translation service. Browsers without them get
 * only the written steps for Chrome's own Translate. The translation is shown
 * next to the original and never saved.
 *
 * Spread into the component's x-data:
 * `x-data="{ ...deviceTranslation({ messages: { ... } }) }"`, with x-ref="original"
 * on the text and x-ref="translation" on an empty, wire:ignore'd panel.
 */
window.deviceTranslation = ({ messages }) => ({
    supported: 'Translator' in self && 'LanguageDetector' in self,
    translating: false,
    translated: false,
    status: '',

    async translate() {
        if (this.translating) {
            return;
        }

        const original = this.$refs.original;
        const text = original.innerText.trim();

        this.translating = true;
        this.status = messages.detecting;

        try {
            const detector = await self.LanguageDetector.create();
            const [best] = await detector.detect(text);
            const sourceLanguage = best?.detectedLanguage;

            if (!sourceLanguage || sourceLanguage === 'und') {
                this.status = messages.unavailable;
                return;
            }

            if (sourceLanguage === 'en') {
                this.status = messages.alreadyEnglish;
                return;
            }

            const pair = { sourceLanguage, targetLanguage: 'en' };

            if ((await self.Translator.availability(pair)) === 'unavailable') {
                this.status = messages.unavailable;
                return;
            }

            const translator = await self.Translator.create({
                ...pair,
                monitor: (monitor) => monitor.addEventListener('downloadprogress', (event) => {
                    this.status = messages.downloading.replace(':percent', Math.round(event.loaded * 100));
                }),
            });

            this.status = messages.translating;

            // Translate text node by text node, so bold, lists and paragraphs stay as they are,
            // and write the result as text only.
            const copy = original.cloneNode(true);
            const walker = document.createTreeWalker(copy, NodeFilter.SHOW_TEXT);
            const nodes = [];
            while (walker.nextNode()) {
                if (walker.currentNode.nodeValue.trim() !== '') {
                    nodes.push(walker.currentNode);
                }
            }

            for (const node of nodes) {
                const leading = node.nodeValue.match(/^\s*/)[0];
                const trailing = node.nodeValue.match(/\s*$/)[0];
                node.nodeValue = leading + (await translator.translate(node.nodeValue.trim())) + trailing;
            }

            copy.removeAttribute('x-ref');
            this.$refs.translation.replaceChildren(copy);
            this.translated = true;
            this.status = '';
        } catch (error) {
            this.status = messages.failed;
        } finally {
            this.translating = false;
        }
    },

    hideTranslation() {
        this.$refs.translation.replaceChildren();
        this.translated = false;
        this.status = '';
    },
});
