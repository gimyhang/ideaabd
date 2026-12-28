<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A text the letter had before it was changed, together with the signatures given to that text. */
class AppointmentLetterVersion extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['data' => 'array', 'consented_at' => 'datetime', 'issued_at' => 'datetime', 'revision' => 'integer'];

    public function fingerprint(): string
    {
        return AppointmentLetter::fingerprintOf($this->data ?? []);
    }
}
