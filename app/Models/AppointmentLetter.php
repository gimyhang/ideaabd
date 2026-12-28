<?php

namespace App\Models;

use App\Support\SchemaCache;
use Illuminate\Database\Eloquent\Model;

/** A representative's appointment letter. The row without a user holds the default wording and the kept authority signature. */
class AppointmentLetter extends Model
{
    protected $fillable = ['user_id', 'data', 'updated_by', 'consented_at', 'consent_ip', 'released_at', 'signature', 'verify_token',
        'issuer_signature', 'issued_at', 'issued_by', 'viewed_at', 'consent_agent', 'request_note', 'request_at', 'revision'];

    protected $casts = ['data' => 'array', 'consented_at' => 'datetime', 'released_at' => 'datetime', 'issued_at' => 'datetime',
        'viewed_at' => 'datetime', 'request_at' => 'datetime', 'revision' => 'integer'];

    /** False until the database update that brought the authority signature and the history has been run. */
    public static function ready(): bool
    {
        return SchemaCache::hasColumn('appointment_letters', 'revision');
    }

    public function versions()
    {
        return $this->hasMany(AppointmentLetterVersion::class)->latest('revision');
    }

    /** The candidate sees it after preliminary approval, and keeps seeing what they have signed. */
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
        ksort($data);

        return sha1(json_encode($data));
    }
}
