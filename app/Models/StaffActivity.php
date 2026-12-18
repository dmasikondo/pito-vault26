<?php

namespace App\Models;

use App\Support\PersonName;
use Database\Factories\StaffActivityFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One recorded change to a staff account: which field, its old and new
 * value (as people read them), and who made the change.
 */
#[Fillable(['user_id', 'actor_id', 'field', 'from_value', 'to_value'])]
class StaffActivity extends Model
{
    /** @use HasFactory<StaffActivityFactory> */
    use HasFactory;

    /**
     * Readable names for the fields that are logged.
     *
     * @var array<string, string>
     */
    public const FIELD_LABELS = [
        'first_name' => 'First name',
        'last_name' => 'Last name',
        'email' => 'Email address',
        'role' => 'Role',
        'department' => 'Department',
        'supervisor' => 'Supervisor',
        'sign_in' => 'Sign-in',
        'status' => 'Account status',
        'invitation' => 'Invitation',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /** Fields whose values are people's names, saved as text when the change was made. */
    private const NAME_FIELDS = ['first_name', 'last_name', 'supervisor'];

    /**
     * The old value as people read it: names are capitalised like everywhere
     * else, including changes recorded before names were capitalised on save.
     */
    public function displayFrom(): ?string
    {
        return $this->displayValue($this->from_value);
    }

    public function displayTo(): ?string
    {
        return $this->displayValue($this->to_value);
    }

    private function displayValue(?string $value): ?string
    {
        return in_array($this->field, self::NAME_FIELDS, true) ? PersonName::format($value) : $value;
    }

    public function fieldLabel(): string
    {
        return __(self::FIELD_LABELS[$this->field] ?? $this->field);
    }
}
