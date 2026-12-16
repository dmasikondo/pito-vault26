<?php

namespace App\Models;

use App\Casts\EncryptedWithReportKey;
use App\Support\Integrity\IntegrityChain;
use Database\Factories\ReportMessageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One message between a reporter and the staff handling their case. Both
 * sides can read it. Create messages through SendReportMessage.
 */
class ReportMessage extends Model
{
    /** @use HasFactory<ReportMessageFactory> */
    use HasFactory;

    public const MAX_LENGTH = 5000;

    protected $fillable = [
        'report_id',
        'user_id',
        'from_reporter',
        'body',
        'submission_id',
    ];

    protected function casts(): array
    {
        return [
            'from_reporter' => 'boolean',
            'body' => EncryptedWithReportKey::class,
        ];
    }

    /**
     * Every message is sealed into the integrity chain as it is written.
     */
    protected static function booted(): void
    {
        static::created(fn (ReportMessage $message): IntegritySeal => app(IntegrityChain::class)->seal($message));
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(Report::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(ReportAttachment::class)->orderBy('id');
    }
}
