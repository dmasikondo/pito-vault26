{{--
    <x-staff.team-size-badge :balance="$this->balance" :size="$supervisor->team_count" />
    Whether a team is above, at or below the fair share, with an icon so it does not rely on colour.
--}}
@props(['balance', 'size'])

<flux:badge size="sm" :color="$balance->statusColor((int) $size)" :icon="$balance->statusIcon((int) $size)" {{ $attributes }}>
    {{ $balance->statusLabel((int) $size) }}
</flux:badge>
