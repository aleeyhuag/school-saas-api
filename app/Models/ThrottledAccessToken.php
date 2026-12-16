<?php

namespace App\Models;

use Laravel\Sanctum\PersonalAccessToken;

/**
 * Sanctum records "last used" on a login token with a database WRITE on every single
 * request. With the database on another continent each write is a full round trip, so
 * every API call paid for bookkeeping nobody reads. This skips that write unless the
 * stored time is more than 5 minutes old; the token itself still works exactly the same.
 */
class ThrottledAccessToken extends PersonalAccessToken
{
    public function save(array $options = [])
    {
        if ($this->exists && array_keys($this->getDirty()) === ['last_used_at']) {
            $previous = $this->getOriginal('last_used_at');

            if ($previous && \Illuminate\Support\Carbon::parse($previous)->gt(now()->subMinutes(5))) {
                return true;
            }
        }

        return parent::save($options);
    }
}
