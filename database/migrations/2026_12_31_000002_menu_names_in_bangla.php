<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Names the menu shows. The starter product categories were written in English; only a row that still has
 * its original English name is renamed, a name the admin has chosen stays. Two misspellings in subject names
 * are corrected. Addresses (slugs) do not change, so every existing link keeps working.
 */
return new class extends Migration
{
    private const PRODUCT = [
        'electronics-mobile' => ['Mobile', 'মোবাইল'], 'electronics-laptop' => ['Laptop', 'ল্যাপটপ'], 'electronics-audio' => ['Audio', 'হেডফোন ও স্পিকার'],
        'electronics-power' => ['Power', 'চার্জার ও পাওয়ার ব্যাংক'], 'electronics-smart-home' => ['Smart Home', 'স্মার্ট হোম'], 'electronics-accessories' => ['Accessories', 'এক্সেসরিজ'],
        'stationery-pen' => ['Pen', 'কলম'], 'stationery-notebook' => ['Notebook', 'খাতা ও নোটবুক'], 'stationery-paper' => ['Paper', 'কাগজ'],
        'stationery-art' => ['Art', 'ছবি আঁকার সামগ্রী'], 'stationery-office' => ['Office', 'অফিস সামগ্রী'], 'stationery-bag' => ['Bag', 'ব্যাগ'],
        'appliance-kitchen' => ['Kitchen', 'রান্নাঘর'], 'appliance-cooling' => ['Cooling', 'ফ্যান ও কুলার'], 'appliance-laundry' => ['Laundry', 'কাপড় ধোয়া ও ইস্ত্রি'],
        'appliance-cleaning' => ['Cleaning', 'পরিষ্কারের যন্ত্র'], 'appliance-personal-care' => ['Personal Care', 'ব্যক্তিগত যত্ন'], 'appliance-lighting' => ['Lighting', 'বাতি'],
        'appliance-heating' => ['Heating', 'হিটার ও গিজার'], 'appliance-small-appliance' => ['Small Appliance', 'ছোট যন্ত্রপাতি'],
    ];

    public function up(): void
    {
        if (Schema::hasTable('product_categories')) {
            foreach (self::PRODUCT as $slug => [$en, $bn]) {
                DB::table('product_categories')->where('slug', $slug)->where('name', $en)->update(['name' => $bn]);
            }
        }
        if (Schema::hasTable('categories')) {
            foreach (['গনিত' => 'গণিত', 'ভৌগলিক' => 'ভৌগোলিক'] as $wrong => $right) {
                foreach (DB::table('categories')->where('name', 'like', "%{$wrong}%")->get(['id', 'name']) as $row) {
                    DB::table('categories')->where('id', $row->id)->update(['name' => str_replace($wrong, $right, $row->name)]);
                }
            }
        }
        foreach (['site_menu_v1', 'site_header_categories_v3'] as $key) {
            try {
                Illuminate\Support\Facades\Cache::forget($key);
            } catch (Throwable) {
            }
        }
    }

    public function down(): void
    {
        foreach (self::PRODUCT as $slug => [$en, $bn]) {
            DB::table('product_categories')->where('slug', $slug)->where('name', $bn)->update(['name' => $en]);
        }
    }
};
