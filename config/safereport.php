<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Tor onion address
    |--------------------------------------------------------------------------
    |
    | The .onion address of this SafeReport installation's Tor hidden service.
    | When set, it is shown on the homepage so reporters can reach the
    | platform through the Tor Browser.
    |
    */

    'onion_url' => env('SAFEREPORT_ONION_URL'),

    /*
    |--------------------------------------------------------------------------
    | Report encryption key
    |--------------------------------------------------------------------------
    |
    | Report text and evidence files are encrypted with this key, kept
    | separate from APP_KEY. Generate it with `php artisan safereport:key`.
    | Back it up somewhere safe: if it is lost, reports cannot be decrypted.
    |
    */

    'encryption_key' => env('SAFEREPORT_ENCRYPTION_KEY'),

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
        'email' => env('SAFEREPORT_ADMIN_EMAIL', 'admin@example.com'),
        'password' => env('SAFEREPORT_ADMIN_PASSWORD'),
    ],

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
    | Quick exit
    |--------------------------------------------------------------------------
    |
    | Where the "Quick exit" button on the report form sends someone who needs
    | to leave the page in a hurry. Pick a neutral, commonly visited site.
    |
    */

    'quick_exit_url' => env('SAFEREPORT_QUICK_EXIT_URL', 'https://www.google.com'),

    /*
    |--------------------------------------------------------------------------
    | Whistleblower policy
    |--------------------------------------------------------------------------
    |
    | A link to the organisation's whistleblower policy, shown at the foot of
    | the report form. When it is not set, the form shows no link.
    |
    */

    'policy_url' => env('SAFEREPORT_POLICY_URL'),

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

    'outside_contact' => env('SAFEREPORT_OUTSIDE_CONTACT'),

    /*
    |--------------------------------------------------------------------------
    | Help site
    |--------------------------------------------------------------------------
    |
    | The user guides and FAQ linked from the staff sidebar. Point this at
    | your own copy if you publish adapted documentation.
    |
    */

    'docs_url' => env('SAFEREPORT_DOCS_URL', 'https://dmasikondo.github.io/safe-report26/'),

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
        'help_assistant_enabled' => (bool) env('SAFEREPORT_AI_HELP_ENABLED', false),
        'provider' => env('SAFEREPORT_AI_PROVIDER', 'groq'),
        'model' => env('SAFEREPORT_AI_MODEL', 'openai/gpt-oss-120b'),
        'context_characters' => (int) env('SAFEREPORT_AI_CONTEXT_CHARACTERS', 12000),
        'max_question_length' => 500,
        'questions_per_minute' => 10,
        'web_search' => (bool) env('SAFEREPORT_AI_WEB_SEARCH', false),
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

    'stale_case_days' => (int) env('SAFEREPORT_STALE_CASE_DAYS', 14),

];
