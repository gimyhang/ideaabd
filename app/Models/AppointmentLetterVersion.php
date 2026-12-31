<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A text the letter had before it was changed, together with the signatures given to that text. */
class AppointmentLetterVersion extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['data' => 'array', 'consented_at' => 'datetime', 'issued_at' => 'datetime', 'revision' => 'integer', 'changes' => 'array', 'extended_to' => 'date', 'extended_pay' => 'float'];

    public const REASONS = ['changed' => 'লেখা বদলেছে', 'season' => 'নতুন মেয়াদের পত্র হয়েছে', 'withdrawn' => 'প্রত্যাহার করা হয়েছে'];

    public function letter()
    {
        return $this->belongsTo(AppointmentLetter::class, 'appointment_letter_id');
    }

    /** who put the new text in its place */
    public function editor()
    {
        return $this->belongsTo(User::class, 'replaced_by')->withTrashed();
    }

    public function lastDay(): ?string
    {
        return $this->extended_to?->toDateString() ?? ($this->data['end_date'] ?? null);
    }

    public function fingerprint(): string
    {
        return AppointmentLetter::fingerprintOf($this->data ?? []);
    }
}
