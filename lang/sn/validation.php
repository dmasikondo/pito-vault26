<?php

/*
 * Validation messages for the reporting pages (DRAFT: not yet checked by a native speaker).
 * Only the rules those forms use are listed; any other rule falls back to
 * lang/en/validation.php. Most report form messages are custom ones in
 * lang/sn.json (see StoreReportRequest::messages()).
 */

return [

    'array' => ':attribute inofanira kuva rondedzero.',
    'between' => [
        'numeric' => ':attribute inofanira kuva pakati pa :min na :max.',
    ],
    'boolean' => ':attribute inofanira kuva hongu kana kwete.',
    'enum' => 'Zvawasarudza pa :attribute hazvishande.',
    'exists' => 'Zvawasarudza pa :attribute hazvishande.',
    'file' => ':attribute inofanira kuva faira.',
    'in' => 'Zvawasarudza pa :attribute hazvishande.',
    'integer' => ':attribute inofanira kuva nhamba.',
    'max' => [
        'array' => ':attribute haigone kupfuura zvinhu :max.',
        'file' => 'Faira :attribute harigone kupfuura :max kilobytes.',
        'string' => ':attribute haigone kupfuura mavara :max.',
    ],
    'mimes' => 'Faira :attribute rinofanira kuva rerudzi: :values.',
    'min' => [
        'string' => ':attribute inofanira kuva nemavara :min zvishoma.',
    ],
    'prohibited' => ':attribute haibvumirwe.',
    'required' => ':attribute inodiwa.',
    'string' => ':attribute inofanira kuva mavara.',
    'uploaded' => 'Faira :attribute harina kukwanisa kutumirwa.',

    'attributes' => [
        'token' => 'kodhi yekutevera',
        'message' => 'meseji',
        'category' => 'rudzi rwenyaya',
        'subject' => 'musoro',
        'body' => 'tsanangudzo',
        'department_id' => 'dhipatimendi',
        'incident_year' => 'gore',
        'incident_month' => 'mwedzi',
        'incident_location' => 'nzvimbo chaiyo',
        'organisation_involved' => 'munhu kana hofisi inobatanidzwa',
        'contact_hint' => 'nzira yekukubata',
        'attachments' => 'humbowo',
        'locale' => 'mutauro',
    ],

];
