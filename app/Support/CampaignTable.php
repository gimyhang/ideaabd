<?php

namespace App\Support;

use App\Models\EventCampaign;

/** Which columns a campaign's list shows. The heading, the rows and the "কলাম" window all ask here. */
final class CampaignTable
{
    /** @return array<string, string> column => heading, only those that mean something for this campaign */
    public static function all(EventCampaign $c): array
    {
        $cols = [
            'select'      => 'টিক দেওয়ার ঘর',
            'reg_no'      => 'নিবন্ধন নম্বর',
            'participant' => $c->isLibrary() ? 'পাঠাগার' : 'নাম ও ছবি',
            'contact'     => 'যোগাযোগ',
            'division'    => 'বিভাগ',
            'district'    => 'জেলা',
            'location'    => 'ঠিকানা',
            'institution' => $c->isWriter() ? 'লেখালেখি' : ($c->isLibrary() ? 'ধরন ও পাঠক' : 'প্রতিষ্ঠান'),
            'fee'         => 'ফি',
            'payment'     => 'পেমেন্ট',
            'status'      => 'অবস্থা',
            'date'        => 'তারিখ',
        ];
        if (! self::hasMoney($c)) {
            unset($cols['fee'], $cols['payment']);
        }
        foreach ($c->custom_fields ?? [] as $i => $f) {
            if (is_array($f)) {
                $cols['custom_' . ($f['name'] ?? $i + 1)] = (string) ($f['label'] ?? $f['name'] ?? 'নিজের ঘর');
            }
        }

        return $cols + ['actions' => 'কাজ'];
    }

    /** A scholarship never takes money from an applicant; other campaigns only when a fee is set. */
    public static function hasMoney(EventCampaign $c): bool
    {
        return $c->has_fee_or_donation && ! $c->isScholarship();
    }

    /** @return array<string, string> the chosen ones, in order */
    public static function shown(EventCampaign $c): array
    {
        $all = self::all($c);
        $saved = $c->table_settings['columns'] ?? null;
        $want = is_array($saved) && $saved ? $saved : ['select', 'reg_no', 'participant', 'contact', 'district', 'location', 'fee', 'payment', 'status', 'date', 'actions'];
        $want[] = 'actions';   // without it nobody could be approved or opened

        return array_filter($all, fn ($key) => in_array($key, $want, true), ARRAY_FILTER_USE_KEY);
    }
}
