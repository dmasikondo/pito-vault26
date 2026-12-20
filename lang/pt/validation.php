<?php

/*
 * Validation messages for the reporting pages.
 * Only the rules those forms use are listed; any other rule falls back to
 * lang/en/validation.php. Most report form messages are custom ones in
 * lang/pt.json (see StoreReportRequest::messages()).
 */

return [

    'array' => 'O campo :attribute tem de ser uma lista.',
    'between' => [
        'numeric' => 'O campo :attribute tem de estar entre :min e :max.',
    ],
    'boolean' => 'O campo :attribute tem de ser verdadeiro ou falso.',
    'enum' => 'O valor escolhido para :attribute não é válido.',
    'exists' => 'O valor escolhido para :attribute não é válido.',
    'file' => 'O campo :attribute tem de ser um ficheiro.',
    'in' => 'O valor escolhido para :attribute não é válido.',
    'integer' => 'O campo :attribute tem de ser um número inteiro.',
    'max' => [
        'array' => 'O campo :attribute não pode ter mais de :max elementos.',
        'file' => 'O ficheiro :attribute não pode ter mais de :max kilobytes.',
        'string' => 'O campo :attribute não pode ter mais de :max caracteres.',
    ],
    'mimes' => 'O ficheiro :attribute tem de ser do tipo: :values.',
    'min' => [
        'string' => 'O campo :attribute tem de ter pelo menos :min caracteres.',
    ],
    'prohibited' => 'O campo :attribute não é permitido.',
    'required' => 'O campo :attribute é obrigatório.',
    'string' => 'O campo :attribute tem de ser texto.',
    'uploaded' => 'Não foi possível carregar o ficheiro :attribute.',

    'attributes' => [
        'token' => 'código de acompanhamento',
        'message' => 'mensagem',
        'category' => 'categoria',
        'subject' => 'assunto',
        'body' => 'descrição',
        'department_id' => 'departamento',
        'incident_year' => 'ano',
        'incident_month' => 'mês',
        'incident_location' => 'local específico',
        'organisation_involved' => 'pessoa ou entidade envolvida',
        'contact_hint' => 'meio de contacto',
        'attachments' => 'provas',
        'locale' => 'idioma',
    ],

];
