<?php

namespace App\Support;

use App\Models\EventCampaign;
use App\Models\EventRegistration;
use App\Services\SmsService;
use Illuminate\Support\Str;

/** Words of a campaign's SMS, taken from that campaign: never another event's name, place or date. */
final class CampaignSms
{
    public const TAGS = ['{name}', '{reg_no}', '{card_url}', '{event_title}', '{venue}', '{date}'];

    public const OFFICE = '01726976982';

    /** Values of the tags that are the same for everyone. An empty one is not known yet. */
    public static function common(EventCampaign $c): array
    {
        $facts = $c->formFacts();
        $clean = fn ($v, string $label) => trim((string) preg_replace('/^\s*' . $label . '\s*[:：]\s*/u', '', (string) $v));

        return [
            '{event_title}' => trim((string) $c->title),
            '{venue}'       => $clean($facts['venue'], 'স্থান'),
            '{date}'        => $clean($facts['date'], '(?:তারিখ|সময়)') ?: ($c->starts_at ? Bn::date($c->starts_at) : ''),
        ];
    }

    /** Why this text cannot be sent yet, or null. A tag nobody can fill would reach people as {venue}. */
    public static function problem(EventCampaign $c, string $text): ?string
    {
        $common = self::common($c);
        $names = ['{venue}' => 'স্থান', '{date}' => 'তারিখ', '{event_title}' => 'কর্মসূচির নাম'];
        foreach ($common as $tag => $value) {
            if ($value === '' && str_contains($text, $tag)) {
                return "এই কর্মসূচিতে {$names[$tag]} লেখা নেই, তাই {$tag} পূরণ করা যাচ্ছে না। ফরম সাজানো থেকে {$names[$tag]} লিখুন, নয়তো বার্তা থেকে {$tag} বাদ দিন।";
            }
        }
        if (preg_match_all('/\{[a-z_]+\}/i', $text, $m) && ($bad = array_diff($m[0], self::TAGS))) {
            return 'এই ট্যাগটি চেনা যায় না: ' . implode(', ', $bad);
        }

        return null;
    }

    public static function fill(EventRegistration $r, string $text, ?EventCampaign $c = null): string
    {
        $c ??= $r->campaign;
        $url = $r->isScholarship() ? $r->scholarshipUrl('print') : $r->securedUrl();

        return strtr($text, ($c ? self::common($c) : []) + ['{name}' => (string) $r->name, '{reg_no}' => (string) $r->registration_number, '{card_url}' => $url]);
    }

    public static function approval(EventRegistration $r): string
    {
        [$no, $title] = self::subject($r);

        return match (true) {
            $r->isLibrary()     => "আইডিয়া প্রকাশন — আপনার পাঠাগারের নিবন্ধন (#{$no}) অনুমোদিত হয়েছে। স্লিপ ডাউনলোড: " . $r->securedUrl(),
            $r->isScholarship() => "আইডিয়া প্রকাশন — '{$title}'-এ আপনার আবেদন (#{$no}) অনুমোদিত হয়েছে। ফরম: " . $r->scholarshipUrl('print'),
            default             => "আইডিয়া প্রকাশন — '{$title}'-এ আপনার নিবন্ধন (#{$no}) অনুমোদিত হয়েছে। কার্ড ডাউনলোড: " . $r->securedUrl(),
        };
    }

    public static function rejection(EventRegistration $r): string
    {
        [$no, $title] = self::subject($r);
        $ask = 'অনুসন্ধানে: ' . (trim((string) $r->campaign?->contact_phone) ?: self::OFFICE);

        return match (true) {
            $r->isLibrary()     => "আইডিয়া প্রকাশন — দুঃখিত, আপনার পাঠাগারের নিবন্ধন (#{$no}) অনুমোদন করা সম্ভব হয়নি। {$ask}",
            $r->isScholarship() => "আইডিয়া প্রকাশন — '{$title}'-এ আপনার আবেদন (#{$no}) গৃহীত হয়নি। {$ask}",
            default             => "আইডিয়া প্রকাশন — দুঃখিত, '{$title}'-এ আপনার নিবন্ধন (#{$no}) বাতিল করা হয়েছে। {$ask}",
        };
    }

    public static function selected(EventRegistration $r): string
    {
        [$no, $title] = self::subject($r);

        return "আইডিয়া প্রকাশন — অভিনন্দন! '{$title}'-এ আপনি (#{$no}) বৃত্তির জন্য প্রাথমিকভাবে নির্বাচিত হয়েছেন। ফরম: " . $r->scholarshipUrl('print');
    }

    /** @return array{0: string, 1: string} */
    private static function subject(EventRegistration $r): array
    {
        $r->loadMissing('campaign');

        return [(string) $r->registration_number, Str::limit(trim((string) $r->campaign?->title) ?: 'কর্মসূচি', 60)];
    }

    /**
     * Who gets the message and what each one reads: one per phone number.
     *
     * @param  iterable<EventRegistration>  $regs
     * @return array{messages: list<array{to: string, message: string}>, no_phone: int, repeated: int, parts: int}
     */
    public static function plan(iterable $regs, EventCampaign $c, string $text, bool $onePerPhone = true): array
    {
        $out = ['messages' => [], 'no_phone' => 0, 'repeated' => 0, 'parts' => 0];
        $seen = [];
        foreach ($regs as $r) {
            $to = PhoneNormalizer::toE164((string) $r->phone);
            if (! $to) {
                $out['no_phone']++;
                continue;
            }
            if ($onePerPhone && isset($seen[$to])) {
                $out['repeated']++;
                continue;
            }
            $seen[$to] = true;
            $r->setRelation('campaign', $c);
            $message = self::fill($r, $text, $c);
            $out['messages'][] = ['to' => $to, 'message' => $message];
            $out['parts'] += SmsService::segments($message);
        }

        return $out;
    }
}
