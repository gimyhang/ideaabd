<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrintRate extends Model
{
    public const GROUPS = ['Paper', 'CTP', 'Press', 'Lamination', 'Cutting', 'Binding', 'Packing', 'Transport', 'Design', 'Other'];

    /**
     * Starter rates (BDT, market estimates; change them in the calculator's Rates panel).
     * Names are exactly what the calculator looks up: paper = [GSM, kind] per ream (cover board
     * too: the calculator divides by 500 for a per-sheet line); Design / Packing / Transport =
     * [work, basis]; lamination and cutting priced per printed sheet (flat work) carry kind "Sheet";
     * everything else is [method, ''].
     */
    public const STARTER = [
        // Paper: per ream
        ['Paper', '55', 'Newsprint', 2100], ['Paper', '60', 'Offset White', 2300], ['Paper', '65', 'Offset White', 2500],
        ['Paper', '70', 'Offset White', 2800], ['Paper', '80', 'Offset White', 3200], ['Paper', '100', 'Offset White', 4000],
        ['Paper', '70', 'Offwhite', 3100], ['Paper', '80', 'Offwhite', 3500],
        ['Paper', '70', 'Cream Munken', 3800], ['Paper', '80', 'Cream Munken', 4200],
        ['Paper', '100', 'Art Paper', 4500], ['Paper', '120', 'Art Paper', 5400],
        // glossy art paper for covers (bought by the ream, like any paper)
        ['Paper', '130', 'Art Paper', 5900], ['Paper', '150', 'Art Paper', 6600], ['Paper', '170', 'Art Paper', 7400],
        ['Paper', '120', 'Matt Art Paper', 5200], ['Paper', '150', 'Matt Art Paper', 6500], ['Paper', '170', 'Matt Art Paper', 7300],
        ['Paper', '80', 'Kraft', 3000],
        ['Paper', '55', 'NCR Top', 3800], ['Paper', '55', 'NCR Middle', 3800], ['Paper', '55', 'NCR Bottom', 3800],
        // Cover board / card: per ream (shown per sheet)
        ['Paper', '250', 'Art Card', 5200], ['Paper', '300', 'Art Card', 5800], ['Paper', '350', 'Art Card', 6800],
        ['Paper', '350', 'Swedish Board', 6500], ['Paper', '200', 'Duplex Board', 3500], ['Paper', '350', 'Duplex Board', 5500],
        ['Paper', '350', 'Grey Board 2.0mm', 9000],
        // Board / card bought by weight: per kg (the calculator weighs each sheet from its size and GSM)
        ['Paper', 'kg', 'Art Card', 140], ['Paper', 'kg', 'Swedish Board', 160], ['Paper', 'kg', 'Matt Card', 145],
        ['Paper', 'kg', 'Ivory Card', 150], ['Paper', 'kg', 'Glossy Card', 150], ['Paper', 'kg', 'Duplex Board', 95],
        ['Paper', 'kg', 'Kraft Board', 90], ['Paper', 'kg', 'Grey Board', 70],
        // Plates: per plate
        ['CTP', 'CTP Thermal', '', 450], ['CTP', 'CTP Violet', '', 400], ['CTP', 'CTCP', '', 350],
        // Press: per 1,000 (per forma / side / run)
        ['Press', 'Offset 1-Color', '', 400], ['Press', 'Offset 2-Color', '', 700], ['Press', 'Offset 4-Color', '', 1400], ['Press', 'Offset 5-Color', '', 1700],
        // Lamination: per copy (book covers) and per sheet (flat work)
        ['Lamination', 'Matt Lamination', '', 3], ['Lamination', 'Glossy Lamination', '', 2.5], ['Lamination', 'Velvet Soft-Touch', '', 6], ['Lamination', 'Spot UV', '', 3],
        ['Lamination', 'Matt Lamination', 'Sheet', 8], ['Lamination', 'Glossy Lamination', 'Sheet', 7], ['Lamination', 'Spot UV', 'Sheet', 10],
        ['Lamination', 'Velvet Soft-Touch', 'Sheet', 14],
        // Cutting: per copy, or per sheet for flat work
        ['Cutting', '3-Knife Trim', '', 0.5], ['Cutting', 'Perforation', '', 0.3], ['Cutting', 'Numbering', '', 0.3],
        ['Cutting', '3-Knife Trim', 'Sheet', 1], ['Cutting', 'Die Cut', 'Sheet', 3], ['Cutting', 'Creasing', 'Sheet', 1.5],
        // Binding: per copy
        ['Binding', 'Perfect Binding', '', 8], ['Binding', 'Thread Sewn + Perfect', '', 14], ['Binding', 'Hardcover / Case', '', 45],
        ['Binding', 'Saddle Stitch (Pin)', '', 2], ['Binding', 'Spiral Ring', '', 15], ['Binding', 'Pad Pasting', '', 3],
        // Packing / transport: per the basis in kind
        ['Packing', 'Poly Bag Wrap', 'Copy', 1.5], ['Packing', 'Master Carton', 'Hundred', 120], ['Packing', 'Paper Band', 'Hundred', 20],
        ['Transport', 'Press to Office', 'Lot', 800], ['Transport', 'Office to Client', 'Lot', 600],
        // Design
        ['Design', 'Layout Design', 'Page', 60], ['Design', 'Layout Design', 'Job', 1500], ['Design', 'Cover Design', 'Job', 3000],
        // Other: by line name
        ['Other', 'Ribbon Bookmark', '', 3],
    ];

    /** Paper kinds the first rate sheet used, and the calculator's names for them. */
    public const LEGACY_KINDS = ['White' => 'Offset White', 'Cream' => 'Cream Munken', 'Art' => 'Art Paper', 'Matt' => 'Matt Art Paper'];

    protected $fillable = ['group', 'item', 'kind', 'rate', 'note', 'updated_by'];

    protected $casts = ['rate' => 'decimal:2'];

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** Fresh sheet: load the starter rates. */
    public static function seedStarterIfEmpty(): void
    {
        if (static::query()->exists()) {
            return;
        }
        static::addMissingStarter();
    }

    /**
     * Rename old paper kinds to the calculator's names, then add starter rates that are missing.
     * A rate somebody already set is never changed.
     */
    public static function addMissingStarter(): int
    {
        foreach (self::LEGACY_KINDS as $old => $new) {
            static::query()->where('group', 'Paper')->where('kind', $old)->get()->each(function (self $row) use ($new) {
                $taken = static::query()->where(['group' => 'Paper', 'item' => $row->item, 'kind' => $new])->exists();
                if (! $taken) {
                    $row->update(['kind' => $new]);
                }
            });
        }

        $added = 0;
        foreach (self::STARTER as [$group, $item, $kind, $rate]) {
            $row = static::query()->firstOrCreate(['group' => $group, 'item' => $item, 'kind' => $kind], ['rate' => $rate]);
            $added += $row->wasRecentlyCreated ? 1 : 0;
        }

        return $added;
    }
}
