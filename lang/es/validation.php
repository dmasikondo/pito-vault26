<?php

/*
 * Validation messages for the reporting pages.
 * Only the rules those forms use are listed; any other rule falls back to
 * lang/en/validation.php. Most report form messages are custom ones in
 * lang/es.json (see StoreReportRequest::messages()).
 */

return [

    'array' => 'El campo :attribute debe ser una lista.',
    'between' => [
        'numeric' => 'El campo :attribute debe estar entre :min y :max.',
    ],
    'boolean' => 'El campo :attribute debe ser verdadero o falso.',
    'enum' => 'El valor elegido para :attribute no es válido.',
    'exists' => 'El valor elegido para :attribute no es válido.',
    'file' => 'El campo :attribute debe ser un archivo.',
    'in' => 'El valor elegido para :attribute no es válido.',
    'integer' => 'El campo :attribute debe ser un número entero.',
    'max' => [
        'array' => 'El campo :attribute no puede tener más de :max elementos.',
        'file' => 'El archivo :attribute no puede pesar más de :max kilobytes.',
        'string' => 'El campo :attribute no puede tener más de :max caracteres.',
    ],
    'mimes' => 'El archivo :attribute debe ser de tipo: :values.',
    'min' => [
        'string' => 'El campo :attribute debe tener al menos :min caracteres.',
    ],
    'prohibited' => 'El campo :attribute no está permitido.',
    'required' => 'El campo :attribute es obligatorio.',
    'string' => 'El campo :attribute debe ser un texto.',
    'uploaded' => 'No se pudo subir el archivo :attribute.',

    'attributes' => [
        'token' => 'código de seguimiento',
        'message' => 'mensaje',
        'category' => 'categoría',
        'subject' => 'asunto',
        'body' => 'descripción',
        'department_id' => 'departamento',
        'incident_year' => 'año',
        'incident_month' => 'mes',
        'incident_location' => 'lugar concreto',
        'organisation_involved' => 'persona u oficina implicada',
        'contact_hint' => 'medio de contacto',
        'attachments' => 'pruebas',
        'locale' => 'idioma',
    ],

];
