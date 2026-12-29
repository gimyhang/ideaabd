<?php

use App\Models\AdminDashboardSetting;
use App\Models\Product;
use App\Support\SiteSetting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/** The grocery family: its starter categories, and its link in a top menu that was saved from the settings page. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('product_categories')) {
            Product::ensureStarterCategories('grocery');
        }

        $saved = Schema::hasTable('admin_dashboard_settings') ? AdminDashboardSetting::where('key', 'header_menu_items')->first() : null;
        $menu = $saved?->value;
        if (!is_array($menu) || $menu === [] || in_array('products.grocery', array_column($menu, 'route'), true)) {
            return;   // the built-in menu has the link already
        }

        // after the last product family of the menu, otherwise at the end
        $at = count($menu);
        foreach (array_values($menu) as $i => $item) {
            if (in_array($item['route'] ?? '', ['products.electronics', 'products.stationery', 'products.appliance'], true)) {
                $at = $i + 1;
            }
        }
        $link = SiteSetting::GROCERY_NAV;
        $link['id'] = (string) (max([0, ...array_map('intval', array_column($menu, 'id'))]) + 1);
        $menu = array_values($menu);
        array_splice($menu, $at, 0, [$link]);
        $saved->update(['value' => $menu]);
        SiteSetting::clearCache();
    }

    public function down(): void
    {
        // the categories may hold products by now, and the menu is the administrator's: both stay
    }
};
