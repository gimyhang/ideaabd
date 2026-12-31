<?php

namespace App\Models;

use App\Support\SchemaCache;
use Illuminate\Database\Eloquent\Model;

/** A representative's appointment letter. The row without a user holds the default wording and the kept authority signature. */
class AppointmentLetter extends Model
{
    protected $fillable = ['user_id', 'data', 'updated_by', 'consented_at', 'consent_ip', 'released_at', 'signature', 'verify_token',
        'issuer_signature', 'issued_at', 'issued_by', 'viewed_at', 'consent_agent', 'request_note', 'request_at', 'revision',
        'extended_to', 'extended_pay', 'requests', 'kept_signatory', 'edited_at'];

    protected $casts = ['data' => 'array', 'consented_at' => 'datetime', 'released_at' => 'datetime', 'issued_at' => 'datetime',
        'viewed_at' => 'datetime', 'request_at' => 'datetime', 'revision' => 'integer', 'extended_to' => 'date', 'extended_pay' => 'float', 'requests' => 'array', 'edited_at' => 'datetime'];

    /** False until the database updates of the letter have been run. */
    public static function ready(): bool
    {
        return SchemaCache::hasColumn('appointment_letters', 'edited_at');
    }

    public function versions()
    {
        return $this->hasMany(AppointmentLetterVersion::class)->latest('id');
    }

    public function editor()
    {
        return $this->belongsTo(User::class, 'updated_by')->withTrashed();
    }

    public function issuer()
    {
        return $this->belongsTo(User::class, 'issued_by')->withTrashed();
    }

    /** Last day of the appointment, the lengthened one when the fair was lengthened. */
    public function lastDay(): ?string
    {
        return $this->extended_to?->toDateString() ?? ($this->data['end_date'] ?? null);
    }

    /** The row that holds the default wording and the kept signature. Two may exist if two were once made at the same moment: the first counts. */
    public static function shared(bool $lock = false): ?self
    {
        return self::whereNull('user_id')->orderBy('id')->when($lock, fn ($q) => $q->lockForUpdate())->first();
    }

    /** Someone at work whose letter is being changed: the text they signed stays in force until they sign the new one, or its own last day. */
    public function inForce(): ?AppointmentLetterVersion
    {
        // for someone not appointed yet a changed letter simply replaces the one before
        if ($this->consented_at || !self::ready() || User::withTrashed()->whereKey($this->user_id)->value('reg_status') !== User::STATUS_APPROVED) {
            return null;
        }
        $last = $this->versions()->whereNotNull('consented_at')->first();

        return $last && $last->reason !== 'withdrawn' && !\App\Support\Appointment::past($last->lastDay()) ? $last : null;
    }

    /** What the candidate wrote and has not been answered yet stands last. @return list<array{at: string, note: string, reply?: string, reply_at?: string, by?: string}> */
    public function conversation(): array
    {
        return array_values((array) ($this->requests ?? []));
    }

    /** Open to the candidate, or signed by them. */
    public function visibleTo(User $user): bool
    {
        return $user->reg_status !== User::STATUS_REJECTED && ($this->released_at || $this->consented_at);
    }

    /** Names the exact text a consent is given to. */
    public function version(): string
    {
        return self::hash($this->data ?? []);
    }

    /** The same, short enough to print on the letter and compare by eye with the QR page: 4F2A-91BC-07DE */
    public function fingerprint(): string
    {
        return self::fingerprintOf($this->data ?? []);
    }

    public static function fingerprintOf(array $data): string
    {
        return implode('-', str_split(strtoupper(substr(self::hash($data), 0, 12)), 4));
    }

    private static function hash(array $data): string
    {
        // what the site itself notes at signing is no part of the text, so the code is the same before and after.
        // Letters of the earlier forms were printed with it counted, and keep that code.
        if (\App\Support\Appointment::form($data) >= 3) {
            $data = array_diff_key($data, array_flip(\App\Support\Appointment::OWN_NOTES));
        }
        ksort($data);

        return sha1(json_encode($data));
    }
}
