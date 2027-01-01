<?php

namespace App\Support;

use App\Http\Middleware\RoleMiddleware;
use App\Models\User;
use Illuminate\Support\Facades\Route;

final class AdminNavigation
{
    private const LABELS = [
        'General' => 'সাধারণ', 'Dashboard' => 'ড্যাশবোর্ড', 'Catalog' => 'ক্যাটালগ', 'Books' => 'বই', 'Electronics' => 'ইলেকট্রনিক্স',
        'Stationery' => 'স্টেশনারি', 'Appliances' => 'যন্ত্রপাতি', 'Grocery' => 'গ্রোসারি', 'Bundles' => 'প্যাকেজ', 'Categories' => 'ক্যাটাগরি', 'Genres' => 'জনরা',
        'Authors' => 'লেখক', 'Publishers' => 'প্রকাশক', 'Ebooks' => 'ই-বুক', 'Titles' => 'সব ই-বুক', 'Club' => 'সাবস্ক্রিপশন',
        'Reports' => 'ই-বুক বিক্রি', 'Royalties' => 'রয়্যালটি', 'Payouts' => 'লেখকের উত্তোলন', 'Logs' => 'লগ',
        'Purchases' => 'ক্রয়', 'Payments' => 'পরিশোধ', 'Supplier ledger' => 'সরবরাহকারী খতিয়ান', 'Raw stock' => 'কাঁচামাল', 'Monthly' => 'মাসিক হিসাব', 'Items' => 'পণ্য স্টক',
        'Inventory' => 'মজুদ ব্যবস্থাপনা',
        'Production' => 'উৎপাদন', 'Stock' => 'বইয়ের স্টক', 'Locations' => 'লোকেশন', 'Transfers' => 'ট্রান্সফার',
        'Wastage' => 'নষ্ট বই', 'Alerts' => 'সতর্কতা', 'Movements' => 'আনা-নেওয়ার খাতা',
        'Accounting' => 'হিসাব', 'Transactions' => 'লেনদেন', 'Invoices' => 'বিল ও চালান', 'Quotations' => 'কোটেশন', 'Calculator' => 'ক্যালকুলেটর',
        'Pre-orders' => 'প্রি-অর্ডার', 'Customer ledger' => 'গ্রাহক খতিয়ান', 'Finance reports' => 'আয়-ব্যয় প্রতিবেদন', 'Seller bills' => 'বিক্রেতার বিল', 'Receipts' => 'মানি রসিদ', 'Tax' => 'উৎসে কর ও ভ্যাট', 'Payroll' => 'বেতন ও মজুরি', 'Employees' => 'কর্মী ও কারিগর',
        'Content' => 'কনটেন্ট', 'Blog' => 'ব্লগ', 'Honorariums' => 'লেখক সম্মানী', 'Webzines' => 'ওয়েবজিন',
        'Sales' => 'বিক্রয়', 'POS' => 'কাউন্টার (POS)', 'Book fair' => 'বইমেলা ও স্টলের হিসাব', 'Fair stalls' => 'বইমেলার স্টল ও সেলার', 'Consignment' => 'কনসাইনমেন্ট', 'Find by cover' => 'বই চিনুন', 'Stock alerts' => 'স্টক সতর্কতা', 'Price tiers' => 'দামের স্তর', 'Orders' => 'অনলাইন অর্ডার', 'Bills' => 'হাতে লেখা অর্ডার', 'Affiliates' => 'অ্যাফিলিয়েট', 'Online payments' => 'কোন পথে কত টাকা',
        'Gateways' => 'পেমেন্ট গেটওয়ে', 'SMS' => 'এসএমএস ও ই-মেইল', 'Requests' => 'বইয়ের অনুরোধ',
        'Users' => 'ব্যবহারকারী', 'Sellers' => 'সেলার', 'Customers' => 'ক্রেতা', 'Approvals' => 'অনুমোদন',
        'Security' => 'নিরাপত্তা', 'Staff' => 'কর্মকর্তা', 'Campaigns' => 'ক্যাম্পেইন', 'Libraries' => 'পাঠাগার', 'Tickets' => 'টিকিট', 'Registrations' => 'নিবন্ধন', 'Inquiries' => 'যোগাযোগ বার্তা',
        'System' => 'সিস্টেম', 'SEO' => 'এসইও', 'Currencies' => 'মুদ্রা', 'Translations' => 'অনুবাদ', 'Communication' => 'যোগাযোগ',
        'Roles' => 'ভূমিকা ও অনুমতি', 'Visitors' => 'ভিজিটর ও নিরাপত্তা', 'Settings' => 'সেটিংস', 'Cache' => 'ক্যাশ ও স্টোরেজ', 'Media' => 'মিডিয়া',
        'Backup' => 'ব্যাকআপ', 'Audit' => 'কার্যক্রমের খাতা', 'Coupons' => 'কুপন', 'Reviews' => 'পাঠকের মন্তব্য', 'Subscribers' => 'ই-মেইল গ্রাহক', 'Seller' => 'বিক্রেতা প্যানেল',
        'Website' => 'ওয়েবসাইট', 'Review queue' => 'অনুমোদনের অপেক্ষায়', 'New' => 'নতুন', 'All purchases' => 'ক্রয় বিল', 'All users' => 'সব ব্যবহারকারী', 'Outreach' => 'কর্মসূচি ও বার্তা', 'Accounts' => 'হিসাবসমূহ',
    ];

    /** Other words people type for a page: its old name in the menu, the English word, a common spelling. */
    private const WORDS = [
        'Categories' => 'বিভাগ শ্রেণি', 'Titles' => 'ইবুক শিরোনাম ebook', 'Club' => 'ক্লাব সদস্য', 'Reports' => 'প্রতিবেদন রিপোর্ট', 'Payouts' => 'উত্তোলন টাকা তোলা',
        'Stock' => 'মজুদ ইনভেন্টরি গুদাম', 'Locations' => 'অবস্থান জায়গা তাক', 'Transfers' => 'স্থানান্তর', 'Wastage' => 'অপচয় ক্ষতি', 'Movements' => 'চলাচল লগ', 'Production' => 'ছাপা বাঁধাই',
        'Pre-orders' => 'অগ্রিম প্রিঅর্ডার দেরি ডেলিভারি', 'Transactions' => 'আয় ব্যয় খরচ', 'Invoices' => 'ইনভয়েস চালান', 'Quotations' => 'দরপত্র কোট', 'Receipts' => 'টাকা পাওয়ার রসিদ', 'Customer ledger' => 'কাস্টমার লেজার বাকি পাওনা', 'Tax' => 'ট্যাক্স ভ্যাট',
        'Finance reports' => 'লাভ ক্ষতি রিপোর্ট', 'Payroll' => 'স্যালারি', 'Employees' => 'স্টাফ', 'Review queue' => 'পর্যালোচনা', 'Honorariums' => 'পাঠকের সম্মানী আইডিয়াপত্র', 'Reviews' => 'রিভিউ রেটিং',
        'Orders' => 'সাইটের অর্ডার ওয়েব', 'Bills' => 'বিল হাতে লেখা', 'Online payments' => 'অনলাইন পেমেন্ট বিকাশ নগদ', 'Gateways' => 'বিকাশ নগদ রকেট', 'POS' => 'পস দোকান', 'Book fair' => 'মেলা', 'Fair stalls' => 'মেলা স্টল সেলার দায়িত্ব', 'Coupons' => 'ছাড় ডিসকাউন্ট',
        'Libraries' => 'গ্রন্থাগার লাইব্রেরি', 'Subscribers' => 'খবরের গ্রাহক নিউজলেটার', 'Visitors' => 'দর্শক বট', 'Find by cover' => 'প্রচ্ছদে খুঁজুন স্ক্যান', 'SMS' => 'মেসেজ ইমেইল', 'Inquiries' => 'মেসেজ কন্টাক্ট',
        'Campaigns' => 'অনুষ্ঠান বৃত্তি ইভেন্ট', 'Staff' => 'সাব অ্যাডমিন কর্মচারী', 'Settings' => 'সেটিং লোগো', 'Media' => 'ছবি গ্যালারি', 'Audit' => 'লগ ইতিহাস', 'All purchases' => 'কেনা সরবরাহ', 'Raw stock' => 'কাগজ কালি',
        'All users' => 'ইউজার গ্রাহক', 'Security' => 'পাসওয়ার্ড', 'Backup' => 'কপি', 'Grocery' => 'মুদি মাছ', 'Appliances' => 'এপ্লায়েন্স',
    ];
    private const DASHBOARD_ACTIONS = [
        'Catalog' => [
            ['route' => 'admin.content.create', 'icon' => 'book-medical', 'label' => 'নতুন বই', 'params' => ['type' => 'books']],
            ['route' => 'admin.content.create', 'icon' => 'folder-plus', 'label' => 'নতুন বিভাগ', 'params' => ['type' => 'categories']],
            ['route' => 'admin.products.create', 'icon' => 'laptop', 'label' => 'ইলেকট্রনিক্স যোগ করুন', 'params' => ['type' => 'electronics']],
            ['route' => 'admin.products.create', 'icon' => 'pen-ruler', 'label' => 'স্টেশনারি যোগ করুন', 'params' => ['type' => 'stationery']],
            ['route' => 'admin.products.create', 'icon' => 'blender', 'label' => 'যন্ত্রপাতি যোগ করুন', 'params' => ['type' => 'appliance']],
            ['route' => 'admin.products.create', 'icon' => 'basket-shopping', 'label' => 'গ্রোসারি যোগ করুন', 'params' => ['type' => 'grocery']],
            ['route' => 'admin.content.create', 'icon' => 'user-pen', 'label' => 'লেখক যোগ করুন', 'params' => ['type' => 'authors']],
            ['route' => 'admin.content.create', 'icon' => 'building', 'label' => 'প্রকাশক যোগ করুন', 'params' => ['type' => 'publishers']],
        ],
        'Ebooks' => [
            ['route' => 'admin.content.create', 'icon' => 'tablet-screen-button', 'label' => 'ই-বুক যোগ করুন', 'params' => ['type' => 'ebooks']],
            ['route' => 'admin.royalty-payout-logs', 'icon' => 'clock-rotate-left', 'label' => 'রয়্যালটি পরিশোধের ইতিহাস'],
        ],
        'Purchases' => [
            ['route' => 'admin.purchases.create', 'icon' => 'cart-plus', 'label' => 'নতুন ক্রয়'],
            ['route' => 'admin.purchases.stationery', 'icon' => 'pencil', 'label' => 'স্টেশনারি ক্রয়'],
            ['route' => 'admin.purchases.electronics', 'icon' => 'microchip', 'label' => 'ইলেকট্রনিক্স ক্রয়'],
            ['route' => 'admin.purchases.grocery', 'icon' => 'basket-shopping', 'label' => 'গ্রোসারি ক্রয়'],
            ['route' => 'admin.purchases.appliance', 'icon' => 'blender', 'label' => 'যন্ত্রপাতি ক্রয়'],
        ],
        'Accounting' => [
            ['route' => 'admin.accounting.invoices.create', 'icon' => 'file-invoice-dollar', 'label' => 'নতুন ইনভয়েস', 'params' => ['type' => 'invoice']],
            ['route' => 'admin.accounting.invoices.create', 'icon' => 'file-pen', 'label' => 'নতুন কোটেশন', 'params' => ['type' => 'quotation']],
        ],
        'Content' => [
            ['route' => 'admin.content.create', 'icon' => 'pen-nib', 'label' => 'ব্লগ লিখুন', 'params' => ['type' => 'blog']],
            ['route' => 'admin.content.create', 'icon' => 'book-open', 'label' => 'নতুন ওয়েবজিন', 'params' => ['type' => 'webzines']],
            ['route' => 'admin.blog-categories', 'icon' => 'folder-tree', 'label' => 'ব্লগের বিভাগ'],
            ['route' => 'admin.content.create', 'icon' => 'folder-plus', 'label' => 'ব্লগের বিভাগ যোগ করুন', 'params' => ['type' => 'blog_categories']],
        ],
        'Sales' => [
            ['route' => 'admin.consignments.create', 'icon' => 'truck-fast', 'label' => 'নতুন কনসাইনমেন্ট'],
        ],
        'Users' => [
            ['route' => 'admin.registrations.index', 'icon' => 'hourglass-half', 'label' => 'অপেক্ষমাণ নিবন্ধন', 'params' => ['status' => 'pending']],
            ['route' => 'admin.registrations.index', 'icon' => 'user-check', 'label' => 'অনুমোদিত নিবন্ধন', 'params' => ['status' => 'approved']],
            ['route' => 'admin.registrations.index', 'icon' => 'user-xmark', 'label' => 'বাতিল নিবন্ধন', 'params' => ['status' => 'rejected']],
        ],
        'Outreach' => [
            ['route' => 'admin.event-campaigns.create', 'icon' => 'calendar-plus', 'label' => 'নতুন ক্যাম্পেইন'],
        ],
        'System' => [
            ['route' => 'admin.profile', 'icon' => 'circle-user', 'label' => 'আমার প্রোফাইল'],
            ['route' => 'admin.reports.print', 'icon' => 'print', 'label' => 'প্রতিবেদন প্রিন্ট'],
        ],
        'Inventory' => [
            ['route' => 'admin.inventory.export', 'icon' => 'file-export', 'label' => 'মজুদের তালিকা রপ্তানি'],
        ],
    ];

    private const ADMIN_ONLY = [
        'admin.roles.index', 'admin.system-settings', 'admin.backup.index', 'admin.cache.manage',
        'admin.audit-logs.index', 'admin.users.security.index', 'admin.sub-admins.index',
        'admin.payments.index', 'admin.currencies.index', 'admin.visitor-reports', 'admin.coupons.index', 'admin.subscribers.index',
    ];

    public static function label(string $name): string
    {
        return self::LABELS[$name] ?? $name;
    }

    /** What the menu search looks through for one link. */
    public static function words(array $item, string|int|null $group = null): string
    {
        return implode(' ', [self::label($item['label']), $item['label'], self::WORDS[$item['label']] ?? '', self::label((string) $group)]);
    }

    public static function groups(?User $user, array $badges = [], bool $actionsOnly = false): array
    {
        $menu = $actionsOnly ? self::DASHBOARD_ACTIONS : [
            null => [
                ['route' => 'admin.dashboard', 'icon' => 'gauge-high', 'label' => 'Dashboard'],
                // the administrator looks at any seller's page from here; staff and sellers have their own "Seller" group
                ['route' => 'subadmin.dashboard', 'icon' => 'store', 'label' => 'সেলার ড্যাশবোর্ড', 'adminOnly' => true],
            ],
            'Catalog' => [
                ['route' => 'admin.books',          'icon' => 'book',          'label' => 'Books'],
                ['route' => 'admin.books.scan',     'icon' => 'camera',        'label' => 'Find by cover'],
                ['route' => 'admin.stock-alerts.index', 'icon' => 'bell', 'label' => 'Stock alerts', 'active' => ['admin.inventory.alerts'],
                 'badge' => $badges['stock'] ?? null, 'badgeClass' => 'bg-warning text-dark'],
                ['route' => 'admin.products.electronics', 'icon' => 'laptop',       'label' => 'Electronics'],
                ['route' => 'admin.products.stationery',  'icon' => 'pen-ruler',    'label' => 'Stationery'],
                ['route' => 'admin.products.appliance',   'icon' => 'blender',      'label' => 'Appliances'],
                ['route' => 'admin.products.grocery',     'icon' => 'basket-shopping', 'label' => 'Grocery'],
                ['route' => 'admin.bundles.index',  'icon' => 'boxes-stacked', 'label' => 'Bundles'],
                ['route' => 'admin.categories',     'icon' => 'folder-tree',   'label' => 'Categories'],
                ['route' => 'admin.genres.index',   'icon' => 'tags',          'label' => 'Genres'],
                ['route' => 'admin.authors',        'icon' => 'pen-fancy',     'label' => 'Authors'],
                ['route' => 'admin.publishers',     'icon' => 'building',      'label' => 'Publishers'],
            ],
            'Ebooks' => [
                ['route' => 'admin.ebooks',                 'icon' => 'tablet-screen-button', 'label' => 'Titles'],
                ['route' => 'admin.subscriptions.index',    'icon' => 'crown',                'label' => 'Club'],
                ['route' => 'admin.ebook-sales-report',     'icon' => 'chart-column',             'label' => 'Reports'],
                ['route' => 'admin.author-royalties.index', 'icon' => 'award',       'label' => 'Royalties'],
                ['route' => 'admin.author-payouts.index',   'icon' => 'hand-holding-dollar',  'label' => 'Payouts', 'active' => ['admin.royalty-payout-logs'],
                 'badge' => $badges['payouts'] ?? null, 'badgeClass' => 'bg-warning text-dark'],
            ],
            // 'active' = other routes that light the same link (create / show / edit pages, sub-pages)
            'Purchases' => [
                ['route' => 'admin.purchases.index',    'icon' => 'cart-flatbed',        'label' => 'All purchases',
                 'active' => ['admin.purchases.create', 'admin.purchases.show', 'admin.purchases.edit']],
                ['route' => 'admin.purchases.payments', 'icon' => 'money-bill-transfer', 'label' => 'Payments'],
                ['route' => 'admin.purchases.ledger',   'icon' => 'truck-field',       'label' => 'Supplier ledger'],
                ['route' => 'admin.purchases.raw.index', 'icon' => 'scroll',             'label' => 'Raw stock', 'active' => ['admin.purchases.raw.*']],
                ['route' => 'admin.purchases.items.stock', 'icon' => 'cubes',    'label' => 'Items',
                 'active' => ['admin.purchases.items.*', 'admin.purchases.stationery', 'admin.purchases.electronics', 'admin.purchases.grocery', 'admin.purchases.appliance']],
                ['route' => 'admin.purchases.monthly-report', 'icon' => 'calendar-days',     'label' => 'Monthly'],
            ],
            'Inventory' => [
                ['route' => 'admin.inventory.index',     'icon' => 'warehouse',          'label' => 'Stock'],
                ['route' => 'admin.production.index',    'icon' => 'print',              'label' => 'Production'],
                ['route' => 'admin.inventory.locations', 'icon' => 'location-dot',       'label' => 'Locations'],
                ['route' => 'admin.inventory.transfers', 'icon' => 'truck-ramp-box',     'label' => 'Transfers'],
                ['route' => 'admin.inventory.wastages',  'icon' => 'trash-can','label' => 'Wastage'],
                ['route' => 'admin.inventory.logs',      'icon' => 'clock-rotate-left',  'label' => 'Movements'],
            ],
            'Accounting' => [
                ['route' => 'admin.accounting.index',                  'icon' => 'arrow-right-arrow-left', 'label' => 'Transactions'],
                ['route' => 'admin.accounting.invoices.index',         'icon' => 'file-invoice-dollar', 'label' => 'Invoices', 'url' => route('admin.accounting.index', ['stream' => 'invoices'])],
                ['route' => 'admin.accounting.invoices.index',         'icon' => 'file-lines',          'label' => 'Quotations', 'type' => 'quotation', 'url' => route('admin.accounting.index', ['stream' => 'invoices', 'type' => 'quotation'])],
                ['route' => 'admin.accounting.invoices.index',         'icon' => 'calculator',          'label' => 'Calculator', 'type' => 'calculator', 'url' => route('admin.accounting.index', ['stream' => 'invoices', 'type' => 'quotation', 'calculator' => '1'])],
                ['route' => 'admin.accounting.pre-orders.index',      'icon' => 'hourglass-half',      'label' => 'Pre-orders'],
                ['route' => 'admin.receipts.index',                   'icon' => 'receipt',             'label' => 'Receipts'],
                ['route' => 'admin.accounting.customer-ledger.index', 'icon' => 'address-book',       'label' => 'Customer ledger'],
                ['route' => 'admin.accounting.tax-vat-deductions.index', 'icon' => 'percent',           'label' => 'Tax'],
                ['route' => 'admin.accounting.reports.index',          'icon' => 'chart-pie',           'label' => 'Finance reports'],
                ['route' => 'admin.accounting.salary.index',           'icon' => 'money-check-dollar',  'label' => 'Payroll'],
                ['route' => 'admin.accounting.employees.index',        'icon' => 'users-gear',          'label' => 'Employees'],
            ],
            'Content' => [
                ['route' => 'admin.blog',                     'icon' => 'newspaper',          'label' => 'Blog'],
                ['route' => 'admin.reviews.index',            'icon' => 'comments',           'label' => 'Reviews',
                 'badge' => $badges['reviews'] ?? null, 'badgeClass' => 'bg-warning text-dark'],
                ['route' => 'admin.moderation',               'icon' => 'clipboard-check',    'label' => 'Review queue'],
                ['route' => 'admin.author-honorariums.index', 'icon' => 'hand-holding-heart', 'label' => 'Honorariums',
                 'badge' => $badges['honorariums'] ?? null, 'badgeClass' => 'bg-danger text-white'],
                ['route' => 'admin.webzines',                 'icon' => 'book-open',          'label' => 'Webzines'],
            ],
            'Sales' => [
                ['route' => 'admin.pos.index',        'icon' => 'cash-register', 'label' => 'POS'],
                ['route' => 'admin.pos.stalls.index', 'icon' => 'person-booth', 'label' => 'Fair stalls', 'active' => ['admin.pos.stalls.*']],
                ['route' => 'admin.pos.stall-report', 'icon' => 'tent',          'label' => 'Book fair'],
                ['route' => 'admin.consignments.index', 'icon' => 'handshake',   'label' => 'Consignment', 'active' => ['admin.consignments.*']],
                ['route' => 'admin.price-tiers.index', 'icon' => 'layer-group',         'label' => 'Price tiers'],
                ['route' => 'admin.coupons.index',    'icon' => 'tag',           'label' => 'Coupons'],
                ['route' => 'admin.ecommerce-orders', 'icon' => 'cart-shopping', 'label' => 'Orders'],
                ['route' => 'admin.orders',           'icon' => 'file-invoice',  'label' => 'Bills'],
                ['route' => 'admin.gateway-reports',  'icon' => 'credit-card',   'label' => 'Online payments'],
                ['route' => 'admin.affiliates.index', 'icon' => 'bullhorn',      'label' => 'Affiliates'],
                ['route' => 'admin.book-requests.index', 'icon' => 'book-medical', 'label' => 'Requests'],
            ],
            'Users' => [
                ['route' => 'admin.users',                   'icon' => 'users',           'label' => 'All users'],
                ['route' => 'admin.customers', 'icon' => 'bag-shopping', 'label' => 'Customers'],
                ['route' => 'admin.registrations.index',   'icon' => 'user-check',      'label' => 'Registrations', 'active' => ['admin.registrations.*'],
                 'badge' => $badges['pending'] ?? null, 'badgeClass' => 'bg-danger text-white'],
                ['route' => 'admin.registrations.index', 'icon' => 'store', 'label' => 'সেলার নিবন্ধন', 'params' => ['type' => 'seller'], 'sub' => true, 'badge' => $badges['sellers'] ?? null, 'badgeClass' => 'bg-warning text-dark'],
                ['route' => 'admin.registrations.index', 'icon' => 'building', 'label' => 'প্রকাশক নিবন্ধন', 'params' => ['type' => 'publisher'], 'sub' => true, 'badge' => $badges['publishers'] ?? null, 'badgeClass' => 'bg-warning text-dark'],
                ['route' => 'admin.registrations.index', 'icon' => 'pen-fancy', 'label' => 'লেখক নিবন্ধন', 'params' => ['type' => 'author'], 'sub' => true, 'badge' => $badges['authors'] ?? null, 'badgeClass' => 'bg-warning text-dark'],
                ['route' => 'admin.registrations.index', 'icon' => 'bag-shopping', 'label' => 'ক্রেতা নিবন্ধন', 'params' => ['type' => 'buyer'], 'sub' => true],
                ['route' => 'admin.seller-ledger.index',   'icon' => 'scale-balanced',  'label' => 'সেলার আয়-ব্যয়', 'active' => ['admin.seller-ledger.*']],
                ['route' => 'admin.seller-control.index',  'icon' => 'sliders',         'label' => 'সেলার নিয়ন্ত্রণ', 'active' => ['admin.seller-control.*']],
                ['route' => 'admin.users.security.index',    'icon' => 'shield-halved',   'label' => 'Security',
                 'badge' => $badges['password_requests'] ?? null, 'badgeClass' => 'bg-danger text-white'],
                ['route' => 'admin.sub-admins.index',        'icon' => 'user-shield',     'label' => 'Staff'],
            ],
            'Outreach' => [
                ['route' => 'admin.event-campaigns.index',   'icon' => 'calendar-check',  'label' => 'Campaigns'],
                ['route' => 'admin.libraries.index',         'icon' => 'book-open-reader','label' => 'Libraries'],
                ['route' => 'admin.subscribers.index',       'icon' => 'envelope',        'label' => 'Subscribers'],
                ['route' => 'admin.tickets.index',           'icon' => 'ticket',          'label' => 'Tickets'],
                ['route' => 'admin.communication.index',     'icon' => 'envelope-open-text', 'label' => 'Inquiries',
                 'badge' => $badges['inquiries'] ?? null, 'badgeClass' => 'bg-warning text-dark'],
                ['route' => 'admin.sms.index',           'icon' => 'comment-sms',     'label' => 'SMS'],
            ],
            'System' => [
                ['route' => 'admin.seo.index',           'icon' => 'magnifying-glass-chart', 'label' => 'SEO'],
                ['route' => 'admin.currencies.index',    'icon' => 'coins',           'label' => 'Currencies'],
                ['route' => 'admin.translations.index',  'icon' => 'language',        'label' => 'Translations'],
                ['route' => 'admin.roles.index',         'icon' => 'key',             'label' => 'Roles'],
                ['route' => 'admin.visitor-reports',     'icon' => 'chart-line',     'label' => 'Visitors'],
                ['route' => 'admin.system-settings',     'icon' => 'gear',            'label' => 'Settings'],
                ['route' => 'admin.payments.index',      'icon' => 'building-columns',     'label' => 'Gateways'],
                ['route' => 'admin.cache.manage',        'icon' => 'bolt',            'label' => 'Cache'],
                ['route' => 'admin.media.index',         'icon' => 'images',          'label' => 'Media'],
                ['route' => 'admin.backup.index',        'icon' => 'database',        'label' => 'Backup'],
                ['route' => 'admin.activity-logs',    'icon' => 'clipboard-list',   'label' => 'Audit'],
            ],
            'Seller' => [
                ['route' => 'subadmin.dashboard',    'icon' => 'chart-simple',         'label' => 'সেলার ড্যাশবোর্ড'],
                ['route' => 'subadmin.bills.create', 'icon' => 'plus-circle',        'label' => 'New'],
                ['route' => 'subadmin.bills.index',  'icon' => 'file-signature', 'label' => 'Seller bills'],
                ['route' => 'subadmin.accounts',     'icon' => 'wallet',             'label' => 'Accounts'],
            ],
            'Website' => [
                ['route' => 'home', 'icon' => 'arrow-up-right-from-square', 'label' => 'Website', 'target' => '_blank'],
            ],
        ];

        foreach ($menu as $group => $items) {
            $menu[$group] = array_filter($items, static function (array $item) use ($user) {
                $route = $item['route'];
                if (! $user || ! Route::has($route)) {
                    return false;
                }
                if ($user->isAdmin()) {
                    return ! str_starts_with($route, 'subadmin.') || ! empty($item['adminOnly']);
                }
                if (! empty($item['adminOnly'])) {
                    return false;
                }

                return ! in_array($route, self::ADMIN_ONLY, true)
                    && ! ($route === 'admin.dashboard' && $user->role === \App\Models\User::ROLE_SELLER)   // sent on to their own
                    && ! \App\Http\Middleware\SellerAtCounter::shut($user, $route)
                    && ($route === 'home' || RoleMiddleware::canOpen($user, $route, $item['params'] ?? []));
            });
        }

        return array_filter($menu);
    }
}
