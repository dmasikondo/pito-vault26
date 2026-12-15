<?php

use App\Notifications\TestPushNotification;
use App\Support\Push\PushSender;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Notification settings')] class extends Component {
    #[Computed]
    public function pushConfigured(): bool
    {
        return app(PushSender::class)->isConfigured();
    }

    #[Computed]
    public function devicesWithPush(): int
    {
        return auth()->user()->pushSubscriptions()->count();
    }

    /**
     * Send a test notification to every device where this staff member turned push on.
     */
    public function sendTest(): void
    {
        if (! $this->pushConfigured || $this->devicesWithPush === 0) {
            Flux::toast(variant: 'warning', text: __('Turn on notifications on this device first.'));

            return;
        }

        auth()->user()->notify(new TestPushNotification);

        Flux::toast(variant: 'success', text: __('Test notification sent. It should appear in a few seconds.'));
    }
}; ?>

<section class="w-full">
    @include('partials.settings-heading')

    <flux:heading class="sr-only">{{ __('Notification settings') }}</flux:heading>

    <x-pages::settings.layout :heading="__('Notifications')" :subheading="__('Get a notification on this device when a case needs you')">
        @if (! $this->pushConfigured)
            <flux:callout icon="information-circle" :heading="__('Push notifications are not set up on this server')">
                <flux:callout.text>{{ __('Ask your technical administrator to generate push keys. You still get notifications in PitoVault and by email.') }}</flux:callout.text>
            </flux:callout>
        @else
            <div
                x-data="{
                    publicKey: @js(config('pitovault.push.public_key')),
                    csrf: @js(csrf_token()),
                    storeUrl: @js(route('staff.push-subscriptions.store')),
                    destroyUrl: @js(route('staff.push-subscriptions.destroy')),
                    supported: 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window && window.isSecureContext,
                    permission: 'Notification' in window ? Notification.permission : 'default',
                    subscribed: false,
                    busy: false,
                    error: '',

                    async init() {
                        if (!this.supported) return;
                        const registration = await navigator.serviceWorker.ready;
                        this.subscribed = Boolean(await registration.pushManager.getSubscription());
                    },
                    keyBytes() {
                        const padded = (this.publicKey + '='.repeat((4 - this.publicKey.length % 4) % 4)).replace(/-/g, '+').replace(/_/g, '/');
                        return Uint8Array.from(atob(padded), (character) => character.charCodeAt(0));
                    },
                    send(method, url, body) {
                        return fetch(url, {
                            method,
                            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': this.csrf },
                            body: JSON.stringify(body),
                        }).then((response) => {
                            if (!response.ok) throw new Error('save failed');
                        });
                    },
                    async turnOn() {
                        this.busy = true;
                        this.error = '';
                        try {
                            this.permission = await Notification.requestPermission();
                            if (this.permission !== 'granted') return;

                            const registration = await navigator.serviceWorker.ready;
                            const subscription = await registration.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: this.keyBytes() });
                            const details = subscription.toJSON();
                            const encodings = PushManager.supportedContentEncodings || ['aes128gcm'];

                            await this.send('POST', this.storeUrl, { endpoint: details.endpoint, keys: details.keys, content_encoding: encodings[0] });
                            this.subscribed = true;
                            this.$wire.$refresh();
                        } catch (exception) {
                            this.error = @js(__('Notifications could not be turned on in this browser. Try again, or use another browser.'));
                        } finally {
                            this.busy = false;
                        }
                    },
                    async turnOff() {
                        this.busy = true;
                        this.error = '';
                        try {
                            const registration = await navigator.serviceWorker.ready;
                            const subscription = await registration.pushManager.getSubscription();
                            if (subscription) {
                                await this.send('DELETE', this.destroyUrl, { endpoint: subscription.endpoint });
                                await subscription.unsubscribe();
                            }
                            this.subscribed = false;
                            this.$wire.$refresh();
                        } catch (exception) {
                            this.error = @js(__('Notifications could not be turned off. Try again.'));
                        } finally {
                            this.busy = false;
                        }
                    },
                }"
                class="space-y-6"
            >
                <div class="space-y-2 text-sm text-zinc-600 dark:text-zinc-400">
                    <p>{{ __('PitoVault can show a notification on this device when a case is assigned to you or your team, when a case you follow changes status, or when something needs an administrator.') }}</p>
                    <p>{{ __('Notifications never include case details. They say only what kind of update it is; open PitoVault to see the case.') }}</p>
                </div>

                <template x-if="!supported">
                    <flux:callout icon="exclamation-triangle" variant="warning" :heading="__('This browser can’t receive push notifications')">
                        <flux:callout.text>{{ __('Use Chrome, Edge or Firefox on a computer or Android phone. iPhones and iPads are not supported yet.') }}</flux:callout.text>
                    </flux:callout>
                </template>

                <template x-if="supported && permission === 'denied'">
                    <flux:callout icon="exclamation-triangle" variant="warning" :heading="__('Notifications are blocked for PitoVault')">
                        <flux:callout.text>{{ __('Allow notifications for this site in your browser’s site settings, then reload this page.') }}</flux:callout.text>
                    </flux:callout>
                </template>

                <div x-show="supported && permission !== 'denied'" class="flex flex-wrap items-center gap-3">
                    <template x-if="!subscribed">
                        <flux:button variant="primary" icon="bell-alert" x-on:click="turnOn()" x-bind:disabled="busy">
                            {{ __('Turn on notifications on this device') }}
                        </flux:button>
                    </template>
                    <template x-if="subscribed">
                        <div class="flex flex-wrap items-center gap-3">
                            <flux:badge color="green" icon="check-circle">{{ __('On for this device') }}</flux:badge>
                            <flux:button variant="ghost" icon="bell-slash" x-on:click="turnOff()" x-bind:disabled="busy">
                                {{ __('Turn off') }}
                            </flux:button>
                        </div>
                    </template>
                </div>

                <p x-show="error" x-text="error" style="display: none" role="alert" class="text-sm text-red-600 dark:text-red-400"></p>

                <flux:separator />

                <div class="space-y-3">
                    <flux:text>
                        {{ trans_choice('{0} Push is not on for any of your devices.|{1} Push is on for 1 of your devices.|[2,*] Push is on for :count of your devices.', $this->devicesWithPush, ['count' => $this->devicesWithPush]) }}
                    </flux:text>
                    <flux:button wire:click="sendTest" icon="paper-airplane" size="sm">
                        {{ __('Send a test notification') }}
                    </flux:button>
                </div>

                <flux:text class="text-xs">
                    {{ __('On a shared computer, turn notifications off before you leave. Signing out also turns them off for this browser.') }}
                </flux:text>
            </div>
        @endif
    </x-pages::settings.layout>
</section>
