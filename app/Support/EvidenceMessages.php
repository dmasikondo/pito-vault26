<?php

namespace App\Support;

/**
 * The evidence picker's error messages in the current language, for
 * resources/js/evidence-files.js. :count and :name are filled in by the script.
 */
class EvidenceMessages
{
    /**
     * @return array{tooMany: string, wrongType: string, tooLarge: string}
     */
    public static function all(): array
    {
        return [
            'tooMany' => __('You can attach at most :count files.'),
            'wrongType' => __(':name: each file must be a photo (JPG, PNG or WEBP) or a PDF.'),
            'tooLarge' => __(':name is larger than 2 MB.'),
        ];
    }
}
