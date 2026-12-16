<?php

namespace App\Support;

use Illuminate\Session\DatabaseSessionHandler;

/**
 * Stores sessions without the visitor's internet address or browser details,
 * so a copy of the database cannot show who visited or sent a report.
 */
class PrivateSessionHandler extends DatabaseSessionHandler
{
    /**
     * Leave out the address and browser details Laravel normally records.
     *
     * @param  array<string, mixed>  $payload
     * @return $this
     */
    protected function addRequestInformation(&$payload): static
    {
        return $this;
    }
}
