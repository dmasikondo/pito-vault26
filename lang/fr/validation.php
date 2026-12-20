<?php

/*
 * Validation messages for the reporting pages.
 * Only the rules those forms use are listed; any other rule falls back to
 * lang/en/validation.php. Most report form messages are custom ones in
 * lang/fr.json (see StoreReportRequest::messages()).
 */

return [

    'array' => 'Le champ :attribute doit être une liste.',
    'between' => [
        'numeric' => 'Le champ :attribute doit être compris entre :min et :max.',
    ],
    'boolean' => 'Le champ :attribute doit être vrai ou faux.',
    'enum' => 'La valeur choisie pour :attribute n\'est pas valide.',
    'exists' => 'La valeur choisie pour :attribute n\'est pas valide.',
    'file' => 'Le champ :attribute doit être un fichier.',
    'in' => 'La valeur choisie pour :attribute n\'est pas valide.',
    'integer' => 'Le champ :attribute doit être un nombre entier.',
    'max' => [
        'array' => 'Le champ :attribute ne peut pas contenir plus de :max éléments.',
        'file' => 'Le fichier :attribute ne peut pas dépasser :max kilo-octets.',
        'string' => 'Le champ :attribute ne peut pas dépasser :max caractères.',
    ],
    'mimes' => 'Le fichier :attribute doit être de type : :values.',
    'min' => [
        'string' => 'Le champ :attribute doit contenir au moins :min caractères.',
    ],
    'prohibited' => 'Le champ :attribute n\'est pas autorisé.',
    'required' => 'Le champ :attribute est obligatoire.',
    'string' => 'Le champ :attribute doit être un texte.',
    'uploaded' => 'Le fichier :attribute n\'a pas pu être envoyé.',

    'attributes' => [
        'token' => 'code de suivi',
        'message' => 'message',
        'category' => 'catégorie',
        'subject' => 'objet',
        'body' => 'description',
        'department_id' => 'service',
        'incident_year' => 'année',
        'incident_month' => 'mois',
        'incident_location' => 'lieu précis',
        'organisation_involved' => 'personne ou service impliqué',
        'contact_hint' => 'moyen de contact',
        'attachments' => 'preuves',
        'locale' => 'langue',
    ],

];
