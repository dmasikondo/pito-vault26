/**
 * Evidence files a reporter has chosen but not yet sent, shared by the report
 * form and the message form on the tracking page. Spread into a component's
 * x-data: `x-data="{ ...evidenceFiles({ maxFiles: 2, maxBytes: 2097152 }), ... }"`.
 *
 * Files stay in the page's memory. Each gets a local blob: URL so it can be
 * previewed (see the report.file-preview-dialog component) without being
 * uploaded or downloaded.
 *
 * `messages` holds the translated error texts (see the report views), with
 * :count and :name placeholders. English is used for any not given.
 */
const defaultMessages = {
    tooMany: 'You can attach at most :count files.',
    wrongType: ':name: each file must be a photo (JPG, PNG or WEBP) or a PDF.',
    tooLarge: ':name is larger than 2 MB.',
};

const fill = (text, values) => Object.entries(values).reduce((result, [key, value]) => result.replaceAll(`:${key}`, value), text);

window.evidenceFiles = ({ maxFiles, maxBytes, allowedTypes = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'], messages = {} }) => ({
    files: [],
    fileError: '',
    dragging: false,
    maxFiles,
    maxBytes,
    allowedTypes,
    fileMessages: { ...defaultMessages, ...messages },

    addFiles(fileList) {
        const messages = [];

        for (const file of Array.from(fileList)) {
            if (this.files.length >= this.maxFiles) {
                messages.push(fill(this.fileMessages.tooMany, { count: this.maxFiles }));
                break;
            }
            if (!this.allowedTypes.includes(file.type)) {
                messages.push(fill(this.fileMessages.wrongType, { name: file.name }));
                continue;
            }
            if (file.size > this.maxBytes) {
                messages.push(fill(this.fileMessages.tooLarge, { name: file.name }));
                continue;
            }
            this.files.push({
                file,
                isImage: file.type.startsWith('image/'),
                isPdf: file.type === 'application/pdf',
                previewUrl: URL.createObjectURL(file),
            });
        }

        this.fileError = messages.join(' ');
    },
    dropFiles(event, disabled = false) {
        this.dragging = false;
        if (!disabled) this.addFiles(event.dataTransfer.files);
    },
    removeFile(index) {
        const [removed] = this.files.splice(index, 1);
        URL.revokeObjectURL(removed.previewUrl);
        this.fileError = '';
    },
    clearFiles() {
        this.files.forEach((entry) => URL.revokeObjectURL(entry.previewUrl));
        this.files = [];
        this.fileError = '';
    },
    previewFile(index, note = null) {
        const entry = this.files[index];

        window.dispatchEvent(new CustomEvent('preview-file', {
            detail: { file: entry.file, name: entry.file.name, size: entry.file.size, type: entry.file.type, note },
        }));
    },
    /** With JavaScript on, files are sent from the list, not from the file input. */
    appendFilesTo(formData, name = 'attachments[]') {
        formData.delete(name);
        this.files.forEach((entry) => formData.append(name, entry.file));
    },
    formatSize(bytes) {
        return (bytes / 1024 / 1024).toFixed(2) + ' MB';
    },
});
