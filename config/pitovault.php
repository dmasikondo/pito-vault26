<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Tor onion address
    |--------------------------------------------------------------------------
    |
    | The .onion address of this PitoVault installation's Tor hidden service.
    | When set, it is shown on the homepage so reporters can reach the
    | platform through the Tor Browser.
    |
    */

    'onion_url' => env('PITOVAULT_ONION_URL'),

    /*
    |--------------------------------------------------------------------------
    | Report encryption key
    |--------------------------------------------------------------------------
    |
    | Report text and evidence files are encrypted with this key, kept
    | separate from APP_KEY. Generate it with `php artisan pitovault:key`.
    | Back it up somewhere safe: if it is lost, reports cannot be decrypted.
    |
    */

    'encryption_key' => env('PITOVAULT_ENCRYPTION_KEY'),

    /*
    |--------------------------------------------------------------------------
    | Initial superadmin account
    |--------------------------------------------------------------------------
    |
    | Used by the SuperAdminSeeder to create the first staff account. When no
    | password is set, a random one is generated and printed once.
    |
    */

    'super_admin' => [
        'email' => env('PITOVAULT_ADMIN_EMAIL', 'admin@example.com'),
        'password' => env('PITOVAULT_ADMIN_PASSWORD'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Second sign-in step for staff
    |--------------------------------------------------------------------------
    |
    | Staff must set up an authenticator app or a passkey before they can open
    | the staff area. On by default, except in the local environment so the demo
    | accounts stay easy to use. Set here and not on an admin page, so nobody
    | who gets into an administrator's account can switch it off.
    |
    */

    'require_second_factor' => (bool) env('PITOVAULT_REQUIRE_SECOND_FACTOR', env('APP_ENV', 'production') !== 'local'),

    /*
    |--------------------------------------------------------------------------
    | Evidence attachments
    |--------------------------------------------------------------------------
    */

    'attachments' => [
        'max_files' => 2,
        'max_kilobytes' => 2048,
        'disk' => 'local',
    ],

    /*
    |--------------------------------------------------------------------------
    | Limits on the public forms
    |--------------------------------------------------------------------------
    |
    | How many reports one connection can send in an hour, and how many wrong
    | tracking tokens it can enter in 10 minutes. Keep these generous: people
    | in one office or on one mobile network can share an address. Everyone
    | using the Tor address shares the larger "shared" allowance, because the
    | server cannot tell them apart. Messages are counted per report.
    |
    */

    'limits' => [
        'reports_per_hour' => (int) env('PITOVAULT_REPORTS_PER_HOUR', 20),
        'shared_reports_per_hour' => (int) env('PITOVAULT_SHARED_REPORTS_PER_HOUR', 100),
        'wrong_tokens' => (int) env('PITOVAULT_WRONG_TOKENS', 20),
        'shared_wrong_tokens' => (int) env('PITOVAULT_SHARED_WRONG_TOKENS', 100),
        'messages_per_hour' => (int) env('PITOVAULT_MESSAGES_PER_HOUR', 20),
    ],

    /*
    |--------------------------------------------------------------------------
    | Quick exit
    |--------------------------------------------------------------------------
    |
    | Where the "Quick exit" button on the report form sends someone who needs
    | to leave the page in a hurry. Pick a neutral, commonly visited site.
    |
    */

    'quick_exit_url' => env('PITOVAULT_QUICK_EXIT_URL', 'https://www.google.com'),

    /*
    |--------------------------------------------------------------------------
    | Whistleblower policy
    |--------------------------------------------------------------------------
    |
    | A link to the organisation's whistleblower policy, shown at the foot of
    | the report form. When it is not set, the form shows no link.
    |
    */

    'policy_url' => env('PITOVAULT_POLICY_URL'),

    /*
    |--------------------------------------------------------------------------
    | Outside contact
    |--------------------------------------------------------------------------
    |
    | An independent body reporters can turn to if they do not trust the
    | organisation's own channels, e.g. "Anti-Corruption Commission hotline
    | 0800 123 456". Shown on the report form and the tracking page when set.
    |
    */

    'outside_contact' => env('PITOVAULT_OUTSIDE_CONTACT'),

    /*
    |--------------------------------------------------------------------------
    | Help site
    |--------------------------------------------------------------------------
    |
    | The user guides and FAQ linked from the staff sidebar and the public
    | footer. The app also serves the guides in docs/ itself at /help, and
    | links to that copy as a backup, because some mobile networks block
    | GitHub Pages. Point this at your own copy if you publish adapted
    | documentation, or at /help to use only the built-in copy.
    |
    */

    'docs_url' => env('PITOVAULT_DOCS_URL', 'https://dmasikondo.github.io/pito-vault26/'),

    /*
    |--------------------------------------------------------------------------
    | AI help assistant
    |--------------------------------------------------------------------------
    |
    | An optional chat page that answers questions from the help guides in
    | docs/. Questions are sent to the chosen AI provider (Groq by default,
    | which has a free tier: set GROQ_API_KEY) and are never stored. Report
    | content is never sent to any AI service. Off by default.
    |
    | Only the guide sections most relevant to each question are sent, up to
    | context_characters, because free tiers allow few tokens per minute.
    |
    */

    'ai' => [
        'help_assistant_enabled' => (bool) env('PITOVAULT_AI_HELP_ENABLED', false),
        'provider' => env('PITOVAULT_AI_PROVIDER', 'groq'),
        'model' => env('PITOVAULT_AI_MODEL', 'openai/gpt-oss-120b'),
        'context_characters' => (int) env('PITOVAULT_AI_CONTEXT_CHARACTERS', 12000),
        'max_question_length' => 500,
        'questions_per_minute' => 10,
        'web_search' => (bool) env('PITOVAULT_AI_WEB_SEARCH', false),
        'web_search_max' => 2,
        'provider_names' => [
            'anthropic' => 'Anthropic',
            'gemini' => 'Google',
            'groq' => 'Groq',
            'mistral' => 'Mistral AI',
            'openai' => 'OpenAI',
            'openrouter' => 'OpenRouter',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Stale cases
    |--------------------------------------------------------------------------
    |
    | Open cases whose status has not changed for this many days are
    | highlighted on the staff reports list.
    |
    */

    'stale_case_days' => (int) env('PITOVAULT_STALE_CASE_DAYS', 14),

    /*
    |--------------------------------------------------------------------------
    | Push notifications for staff
    |--------------------------------------------------------------------------
    |
    | Staff can turn on browser push notifications on the Notifications
    | settings page. Pushes are sent empty: they only wake the staff member's
    | browser, which then fetches the notification from PitoVault while signed
    | in, so no case information passes through the browser maker's push
    | service. Generate the keys with: php artisan pitovault:push-keys
    | Changing the keys disconnects every device that has push turned on.
    |
    */

    'push' => [
        'public_key' => env('PITOVAULT_PUSH_PUBLIC_KEY'),
        'private_key' => env('PITOVAULT_PUSH_PRIVATE_KEY'),
        'subject' => env('PITOVAULT_PUSH_SUBJECT', 'mailto:'.env('PITOVAULT_ADMIN_EMAIL', 'admin@example.com')),
    ],

    /*
    |--------------------------------------------------------------------------
    | Website languages
    |--------------------------------------------------------------------------
    |
    | The languages visitors can choose for the reporting pages, by code, with
    | their name written in that language. Translations live in lang/. A draft
    | translation has not yet been checked by a native speaker, and pages in
    | it say so. Visitors start in their browser's language when it is listed
    | here, and in APP_LOCALE otherwise.
    |
    */

    'locales' => [
        'en' => ['name' => 'English', 'draft' => false],
        'sn' => ['name' => 'chiShona', 'draft' => true],
        'nd' => ['name' => 'isiNdebele', 'draft' => true],
        'pt' => ['name' => 'Português', 'draft' => false],
        'fr' => ['name' => 'Français', 'draft' => false],
        'es' => ['name' => 'Español', 'draft' => false],
    ],

];
