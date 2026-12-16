<?php

namespace App\Enums;

use App\Models\Report;
use App\Models\ReportActivity;
use App\Models\ReportAttachment;
use App\Models\ReportMessage;
use Illuminate\Database\Eloquent\Model;

/**
 * The kinds of record sealed in the integrity chain.
 */
enum IntegrityRecordTypeEnum: string
{
    case REPORT = 'report';
    case ATTACHMENT = 'attachment';
    case ACTIVITY = 'activity';
    case MESSAGE = 'message';

    /**
     * @return class-string<Model>
     */
    public function modelClass(): string
    {
        return match ($this) {
            self::REPORT => Report::class,
            self::ATTACHMENT => ReportAttachment::class,
            self::ACTIVITY => ReportActivity::class,
            self::MESSAGE => ReportMessage::class,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::REPORT => 'Report submission',
            self::ATTACHMENT => 'Evidence file',
            self::ACTIVITY => 'Case activity',
            self::MESSAGE => 'Message',
        };
    }

    public static function forModel(Model $model): self
    {
        return match (true) {
            $model instanceof Report => self::REPORT,
            $model instanceof ReportAttachment => self::ATTACHMENT,
            $model instanceof ReportActivity => self::ACTIVITY,
            $model instanceof ReportMessage => self::MESSAGE,
        };
    }
}
