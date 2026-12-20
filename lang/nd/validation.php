<?php

/*
 * Validation messages for the reporting pages (DRAFT: not yet checked by a native speaker).
 * Only the rules those forms use are listed; any other rule falls back to
 * lang/en/validation.php. Most report form messages are custom ones in
 * lang/nd.json (see StoreReportRequest::messages()).
 */

return [

    'array' => ':attribute kumele ibe luhlu.',
    'between' => [
        'numeric' => ':attribute kumele ibe phakathi kuka-:min lo-:max.',
    ],
    'boolean' => ':attribute kumele ibe yebo kumbe hatshi.',
    'enum' => 'Okukhethileyo ku-:attribute akusebenzi.',
    'exists' => 'Okukhethileyo ku-:attribute akusebenzi.',
    'file' => ':attribute kumele ibe yifayela.',
    'in' => 'Okukhethileyo ku-:attribute akusebenzi.',
    'integer' => ':attribute kumele ibe yinombolo.',
    'max' => [
        'array' => ':attribute ayingeke idlule izinto ezingu-:max.',
        'file' => 'Ifayela :attribute alingeke lidlule ama-kilobyte angu-:max.',
        'string' => ':attribute ayingeke idlule izinhlamvu ezingu-:max.',
    ],
    'mimes' => 'Ifayela :attribute kumele libe ngelohlobo: :values.',
    'min' => [
        'string' => ':attribute kumele ibe lezinhlamvu ezingu-:min okungenani.',
    ],
    'prohibited' => ':attribute akuvunyelwa.',
    'required' => ':attribute iyadingeka.',
    'string' => ':attribute kumele ibe yimibhalo.',
    'uploaded' => 'Ifayela :attribute alikwazanga ukuthunyelwa.',

    'attributes' => [
        'token' => 'ikhodi yokulandelela',
        'message' => 'umlayezo',
        'category' => 'uhlobo lodaba',
        'subject' => 'isihloko',
        'body' => 'incazelo',
        'department_id' => 'umnyango',
        'incident_year' => 'umnyaka',
        'incident_month' => 'inyanga',
        'incident_location' => 'indawo eqondileyo',
        'organisation_involved' => 'umuntu kumbe ihofisi ethintekayo',
        'contact_hint' => 'indlela yokuxhumana',
        'attachments' => 'ubufakazi',
        'locale' => 'ulimi',
    ],

];
