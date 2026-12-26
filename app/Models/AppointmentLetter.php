<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A representative's appointment letter. The row without a user holds the default wording. */
class AppointmentLetter extends Model
{
    protected $fillable = ['user_id', 'data', 'updated_by', 'consented_at', 'consent_ip', 'released_at', 'signature', 'verify_token'];

    protected $casts = ['data' => 'array', 'consented_at' => 'datetime', 'released_at' => 'datetime'];

    /** The candidate sees it after preliminary approval, and keeps seeing what they have signed. */
    public function visibleTo(User $user): bool
    {
        return $user->reg_status !== User::STATUS_REJECTED && ($this->released_at || $this->consented_at);
    }

    /** Names the exact text a consent is given to. */
    public function version(): string
    {
        $data = $this->data;
        ksort($data);

        return sha1(json_encode($data));
    }
}
