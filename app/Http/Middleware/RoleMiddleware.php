<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RoleMiddleware
{
    /**
     * Map of admin route names to required granular permissions.
     */
    public const ROUTE_PERMISSION_MAP = [
        // Dashboard & Metrics
        'admin.dashboard'                          => 'dashboard.view',
        'admin.system.database-update'             => 'settings.manage',
        'admin.index'                              => 'dashboard.view',
        
        // Catalog & Books
        'admin.books'                              => 'catalog.view',
        'admin.books.sync-serials'                 => 'catalog.stock_update',
        'admin.books.generate-serial'              => 'catalog.stock_update',
        'admin.books.print-labels'                 => 'catalog.view',
        // finding a book from its cover is reading the catalogue (the POS uses it too)
        'admin.books.scan'                         => 'pos.operate|catalog.view',
        'admin.books.scan.index'                   => 'pos.operate|catalog.view',
        'admin.books.scan.build'                   => 'pos.operate|catalog.view',
        'admin.books.scan.lookup'                  => 'pos.operate|catalog.view',
        'admin.books.toggle-status'                => 'catalog.edit',
        'admin.books.approve'                      => 'catalog.edit',
        'admin.books.reject'                       => 'catalog.edit',
        'admin.books.quick-stock'                  => 'catalog.stock_update',
        'admin.books.quick-update'                 => 'catalog.edit',
        'admin.categories'                         => 'catalog.view',
        'admin.authors'                            => 'catalog.view',
        'admin.authors.quick-store'                => 'catalog.create',
        'admin.authors.quick-update'               => 'catalog.edit',
        'admin.publishers'                         => 'catalog.view',
        'admin.same-names'                         => 'catalog.edit',
        'admin.same-names.merge'                   => 'catalog.edit',
        'admin.same-names.undo'                    => 'catalog.edit',
        'admin.publishers.quick-store'             => 'catalog.create',
        'admin.publishers.quick-update'            => 'catalog.edit',
        'admin.bundles.index'                      => 'catalog.view',
        'admin.bundles.store'                      => 'catalog.create',
        
        // Orders, POS & Sales
        'admin.orders'                             => 'orders.view',
        'admin.ecommerce-orders'                   => 'orders.view',
        'admin.ecommerce-orders.show'              => 'orders.view',
        'admin.ecommerce-orders.pulse'             => 'orders.view',
        'admin.ecommerce-orders.update'            => 'orders.manage',
        'admin.ecommerce-orders.status'            => 'orders.manage',
        'admin.ecommerce-orders.destroy'           => 'orders.cancel_refund',
        'admin.ecommerce-orders.return'            => 'orders.cancel_refund',
        'admin.ecommerce-orders.restore'           => 'orders.cancel_refund',
        'admin.ecommerce-orders.export'            => 'orders.view',
        'admin.ecommerce-orders.create'            => 'orders.manage',
        'admin.ecommerce-orders.store'             => 'orders.manage',
        'admin.ecommerce-orders.items'             => 'orders.manage',
        'admin.ecommerce-orders.bulk'              => 'orders.manage',
        'admin.ecommerce-orders.invoice'           => 'orders.invoice_generate',
        'admin.ecommerce-orders.slip'              => 'orders.invoice_generate',
        'admin.ecommerce-orders.paper'             => 'orders.invoice_generate',
        'admin.pos.index'                          => 'pos.operate',
        'admin.pos.checkout'                       => 'pos.operate',
        'admin.pos.void'                           => 'pos.operate',
        'admin.gateway-reports'                    => 'orders.view',
        'admin.payments.index'                     => 'orders.view',
        
        // Accounting, Invoices & Payroll
        'admin.purchases.stationery'               => 'purchases.manage',
        'admin.purchases.electronics'              => 'purchases.manage',
        'admin.purchases.grocery'                  => 'purchases.manage',
        'admin.purchases.items.store'              => 'purchases.manage',
        'admin.purchases.items.products'           => 'purchases.manage',
        'admin.purchases.items.stock'              => 'purchases.manage',
        'admin.production.index'                   => 'catalog.view',
        'admin.production.books'                   => 'catalog.view',
        'admin.production.store'                   => 'catalog.stock_update',
        'admin.production.destroy'                 => 'catalog.stock_update',
        'admin.accounting.index'                   => 'accounting.view',
        'admin.receipts.index'                     => 'accounting.view|accounting.ledger_manage',
        'admin.receipts.print'                     => 'accounting.view|accounting.ledger_manage',
        'admin.accounting.entries.store'           => 'accounting.ledger_manage',
        'admin.accounting.entries.destroy'         => 'accounting.ledger_manage',
        'admin.accounting.invoices.index'          => 'accounting.view',
        'admin.accounting.pre-orders.index'        => 'accounting.view',
        'admin.accounting.pre-orders.export'       => 'accounting.view',
        'admin.accounting.pre-orders.mark'         => 'accounting.ledger_manage',
        'admin.accounting.pre-orders.deliver'      => 'accounting.ledger_manage',
        'admin.accounting.paper'                   => 'accounting.view',
        'admin.accounting.invoices.item-suggest'   => 'accounting.ledger_manage',
        'admin.accounting.print-rates.index'       => 'accounting.ledger_manage',
        'admin.accounting.print-rates.store'       => 'accounting.ledger_manage',
        'admin.accounting.print-rates.adjust'      => 'accounting.ledger_manage',
        'admin.accounting.print-rates.destroy'     => 'accounting.ledger_manage',
        'admin.accounting.invoices.export'         => 'accounting.view',
        'admin.accounting.invoices.bulk-action'    => 'accounting.ledger_manage',
        'admin.accounting.invoices.create'         => 'accounting.ledger_manage',
        'admin.accounting.invoices.store'          => 'accounting.ledger_manage',
        'admin.accounting.invoices.show'           => 'accounting.view',
        'admin.accounting.invoices.edit'           => 'accounting.ledger_manage',
        'admin.accounting.invoices.update'         => 'accounting.ledger_manage',
        'admin.accounting.invoices.quick-payment'  => 'accounting.ledger_manage',
        'admin.accounting.invoices.duplicate'      => 'accounting.ledger_manage',
        'admin.accounting.invoices.quick-sms'      => 'accounting.ledger_manage',
        'admin.accounting.invoices.destroy'        => 'accounting.ledger_manage',
        'admin.accounting.invoices.payments.store' => 'accounting.ledger_manage',
        'admin.accounting.customer-ledger.index'   => 'accounting.view',
        'admin.accounting.customer-ledger.payments.store' => 'accounting.ledger_manage',
        'admin.accounting.reports.index'           => 'accounting.reports',
        // TDS & VDS register: reading is a report, recording certificates / adjustments changes the books
        'admin.accounting.tax-vat-deductions.update'   => 'accounting.ledger_manage',
        'admin.accounting.tax-vat-deductions.bulk'     => 'accounting.ledger_manage',
        'admin.accounting.tax-vat-deductions.settings' => 'accounting.ledger_manage',
        'admin.accounting.salary.index'            => 'accounting.salary_disburse',
        'admin.accounting.salary.store'            => 'accounting.salary_disburse',
        'admin.purchases.index'                    => 'purchases.manage',
        'admin.purchases.create'                   => 'purchases.manage',
        'admin.purchases.store'                    => 'purchases.manage',
        'admin.purchases.payments'                 => 'purchases.manage',
        'admin.purchases.payments.store'           => 'purchases.pay',
        'admin.purchases.payments.destroy'         => 'purchases.delete',
        'admin.purchases.destroy'                  => 'purchases.delete',
        'admin.purchases.raw.moves.destroy'        => 'purchases.delete',
        'admin.purchases.ledger'                   => 'purchases.manage',
        'admin.purchases.monthly-report'           => 'purchases.manage',
        
        // HR, Staff & Team
        'admin.accounting.employees.index'         => 'staff.view',
        'admin.accounting.employees.store'         => 'staff.manage',
        'admin.accounting.employees.update'        => 'staff.manage',
        'admin.accounting.employees.destroy'       => 'staff.manage',
        'admin.accounting.employees.ledger'        => 'staff.view',
        'admin.accounting.employees.work-logs.index'   => 'staff.worklog_verify',
        'admin.accounting.employees.work-logs.store'   => 'staff.worklog_verify',
        'admin.accounting.employees.work-logs.destroy' => 'staff.worklog_verify',
        'admin.sub-admins.index'                   => 'roles.manage',
        'admin.sub-admins.create'                  => 'roles.manage',
        'admin.sub-admins.store'                   => 'roles.manage',
        
        // Editorial & Content
        'admin.blog'                               => 'editorial.view',
        'admin.blog.details'                       => 'editorial.view',
        'admin.blog.settings.update'               => 'editorial.publish',
        'admin.blog.toggle-status'                 => 'editorial.publish',
        'admin.blog.destroy'                       => 'editorial.publish',
        'admin.author-honorariums.index'           => 'editorial.honorarium',
        'admin.author-honorariums.status'          => 'editorial.honorarium',
        'admin.webzines'                           => 'editorial.view',
        'admin.content.create'                     => 'editorial.create',
        'admin.content.store'                      => 'editorial.create',
        'admin.content.edit'                       => 'editorial.publish',
        'admin.content.approve'                    => 'editorial.publish',
        'admin.content.reject'                     => 'editorial.publish',
        
        // Digital Marketing & Growth
        // visitors & IP security: VisitorReportController lets only the admin in
        'admin.visitor-reports'                    => 'roles.manage',
        'admin.affiliates.index'                   => 'marketing.affiliates_manage',
        'admin.affiliates.store'                   => 'marketing.affiliates_manage',
        'admin.affiliates.payout'                  => 'marketing.affiliates_manage',
        'admin.media.index'                        => 'marketing.banners_manage',
        
        // Support & CRM
        'admin.tickets.index'                      => 'support.view',
        'admin.tickets.show'                       => 'support.view',
        'admin.tickets.reply'                      => 'support.reply',
        'admin.tickets.status'                     => 'support.reply',
        'admin.customers'                          => 'users.view',
        'admin.customer-registrations'             => 'users.view',
        'admin.customers.toggle-verification'      => 'users.manage',
        'admin.customers.broadcast'                => 'support.broadcast',
        'admin.sms.index'                          => 'support.broadcast',
        'admin.sms.balance'                        => 'support.broadcast',
        'admin.sms.send-test'                      => 'support.broadcast',
        'admin.sms.campaign'                       => 'support.broadcast',
        'admin.sms.settings.verify'                => 'settings.manage',
        'admin.sms.settings'                       => 'settings.manage',
        'admin.sms.send-email-test'                => 'support.broadcast',
        'admin.sms.smtp-settings'                  => 'settings.manage',
        'admin.sms.send-otp-test'                  => 'support.broadcast',
        'admin.book-requests.index'                => 'support.view',
        'admin.book-requests.update'               => 'support.reply',
        
        // E-Books & Royalties
        'admin.ebooks'                             => 'ebooks.view',
        'admin.ebooks.settings'                    => 'ebooks.manage',
        'admin.ebooks.toggle-status'               => 'ebooks.manage',
        'admin.ebooks.approve'                     => 'ebooks.manage',
        'admin.ebooks.reject'                      => 'ebooks.manage',
        'admin.ebooks.review'                      => 'ebooks.manage',
        'admin.ebooks.file'                        => 'ebooks.manage',
        'admin.ebooks.upload'                      => 'editorial.create',
        'admin.subscriptions.index'                => 'ebooks.manage',
        'admin.ebook-sales-report'                 => 'ebooks.view',
        'admin.author-royalties.index'             => 'royalties.manage',
        'admin.author-payouts.index'               => 'royalties.manage',
        'admin.royalty-payout-logs'                => 'royalties.manage',
        
        // Security, Roles & Settings
        'admin.users'                              => 'users.view|users.manage',
        'admin.event-campaigns.index'              => 'users.view',
        'admin.event-campaigns.create'             => 'users.manage',
        'admin.event-campaigns.store'              => 'users.manage',
        'admin.event-campaigns.show'               => 'users.view',
        'admin.event-campaigns.edit'               => 'users.manage',
        'admin.event-campaigns.update'             => 'users.manage',
        'admin.event-campaigns.destroy'            => 'users.manage',
        'admin.event-campaigns.clone'              => 'users.manage',
        'admin.event-campaigns.toggle-status'      => 'users.manage',
        'admin.event-campaigns.update-title'       => 'users.manage',
        'admin.event-campaigns.table-settings'     => 'users.manage',
        'admin.event-campaigns.card-design'        => 'users.manage',
        'admin.event-campaigns.upload-object'      => 'users.manage',
        'admin.event-campaigns.registrations.store' => 'users.manage',
        'admin.event-campaigns.registrations.update' => 'users.manage',
        'admin.event-campaigns.registrations.destroy' => 'users.manage',
        'admin.event-campaigns.registrations.toggle-scholarship' => 'users.manage',
        'admin.event-campaigns.registrations.toggle-approval' => 'users.manage',
        'admin.event-campaigns.registrations.quick-status'    => 'users.manage',
        'admin.event-campaigns.registrations.viva-evaluation' => 'users.manage',
        'admin.event-campaigns.registrations.print' => 'users.view',
        'admin.event-campaigns.registrations.pdf'   => 'users.view',
        'admin.event-campaigns.print-all'          => 'users.view',
        'admin.event-campaigns.registrations.send-sms' => 'users.manage',
        'admin.event-campaigns.registrations.convert-to-writer' => 'users.manage',
        'admin.event-campaigns.bulk-action'        => 'users.manage',
        'admin.event-campaigns.export'             => 'users.view',
        // fee, end date and on/off sit in the form studio; the rest changes people's numbers and places
        'admin.event-campaigns.form-customizer'    => 'users.manage',
        'admin.event-campaigns.logo-settings'      => 'users.manage',
        'admin.event-campaigns.bulk-resolve-geo'   => 'users.manage',
        'admin.event-campaigns.registrations.sync-user-phone' => 'users.manage',
        'admin.event-campaigns.registrations.resolve-geo-conflict' => 'users.manage',
        'admin.event-campaigns.registrations.dialogs' => 'users.view',
        'admin.event-campaigns.registrations.coupon' => 'users.view',
        'admin.event-campaigns.cards.download-all' => 'users.view',
        'admin.event-campaigns.coupons'            => 'users.view',
        'admin.event-campaigns.tab'                => 'users.view',
        'admin.registrations.index'                => 'users.view|users.manage',
        'admin.registrations.authors'              => 'users.view|users.manage',
        'admin.registrations.publishers'           => 'users.view|users.manage',
        'admin.registrations.sellers'              => 'users.view|users.manage',
        'admin.registrations.customers'            => 'users.view|users.manage',
        'admin.registrations.approvals'            => 'users.view|users.manage',
        'admin.registrations.show'                 => 'users.view|users.manage',
        'admin.registrations.details'              => 'users.view|users.manage',
        'admin.registrations.print'                => 'users.view|users.manage',
        'admin.registrations.pay-plan'             => 'users.manage',
        'admin.registrations.document-preview'     => 'users.manage',
        'admin.registrations.document'             => 'users.manage',
        'admin.registrations.seller-document'      => 'users.manage',
        'admin.registrations.pay'                  => 'users.manage',
        'admin.registrations.verify-bills'         => 'users.manage',
        'admin.registrations.payout'               => 'users.manage',
        'admin.registrations.payout-void'          => 'users.manage',
        'admin.registrations.receipt'              => 'users.manage',
        'admin.registrations.edit'                 => 'users.manage',
        'admin.registrations.approve'              => 'users.manage',
        'admin.registrations.reject'               => 'users.manage',
        'admin.users.security.index'               => 'security.sessions',
        // Roles and staff access are changed only from the roles page, which only the administrator opens:
        // a staff member with roles.manage must not be able to raise their own role or grant themselves permissions.
        'admin.roles.index'                        => self::ADMIN_ONLY,
        'admin.roles.update'                       => self::ADMIN_ONLY,
        'admin.roles.store'                        => self::ADMIN_ONLY,
        'admin.roles.edit'                         => self::ADMIN_ONLY,
        'admin.roles.destroy'                      => self::ADMIN_ONLY,
        'admin.roles.clone'                        => self::ADMIN_ONLY,
        'admin.staff.inspector'                    => self::ADMIN_ONLY,
        'admin.staff.direct-permissions'           => self::ADMIN_ONLY,
        'admin.staff.toggle-status'                => self::ADMIN_ONLY,
        'admin.staff.terminate-sessions'           => self::ADMIN_ONLY,
        'admin.staff.force-password-reset'         => self::ADMIN_ONLY,
        'admin.staff.update-role'                  => self::ADMIN_ONLY,
        'admin.activity-logs'                      => 'activity_logs.view',
        'admin.audit-logs.index'                   => 'activity_logs.view',
        'admin.system-settings'                    => 'settings.manage',
        'admin.system-settings.update'             => 'settings.manage',
        'admin.system-settings.clear-cache'        => 'settings.manage',
        'admin.system-settings.health'             => 'settings.manage',
        'admin.system-settings.export'             => 'settings.manage',
        'admin.system-settings.import'             => 'settings.manage',
        'admin.system-settings.history'            => 'settings.manage',
        'admin.system-settings.restore'            => 'settings.manage',
        'admin.cache.manage'                       => 'settings.manage',
        'admin.currencies.index'                   => 'settings.manage',
        'admin.translations.index'                 => 'editorial.view',
        // contact-form inbox: read = support.view, act = support.reply; export / purge are checked for the admin in the controller
        'admin.communication.index'                => 'support.view',
        'admin.communication.list'                 => 'support.view',
        'admin.communication.poll'                 => 'support.view',
        'admin.communication.show'                 => 'support.view',
        'admin.communication.status'               => 'support.reply',
        'admin.communication.star'                 => 'support.reply',
        'admin.communication.note'                 => 'support.reply',
        'admin.communication.reply'                => 'support.reply',
        'admin.communication.log'                  => 'support.reply',
        'admin.communication.restore'              => 'support.reply',
        'admin.communication.destroy'              => 'support.reply',
        'admin.communication.bulk'                 => 'support.reply',
        'admin.communication.export'               => self::ADMIN_ONLY,
        'admin.seo.index'                          => 'settings.manage',
        'admin.seo.scanner'                        => 'settings.manage',
        'admin.seo.scan-ajax'                      => 'settings.manage',
        'admin.seo.batch-scan'                     => 'settings.manage',
        'admin.seo.scan-plan'                      => 'settings.manage',
        'admin.seo.scan-step'                      => 'settings.manage',
        'admin.seo.analyze'                        => 'settings.manage',
        'admin.seo.fix'                            => 'settings.manage',
        'admin.seo.pages'                          => 'settings.manage',
        'admin.seo.pages.update'                   => 'settings.manage',
        'admin.seo.sitemap'                        => 'settings.manage',
        'admin.seo.sitemap.data'                   => 'settings.manage',
        'admin.seo.sitemap.regenerate'             => 'settings.manage',
        'admin.seo.ping'                           => 'settings.manage',
        'admin.seo.redirects'                      => 'settings.manage',
        'admin.seo.redirects.store'                => 'settings.manage',
        'admin.seo.redirects.delete'               => 'settings.manage',
        'admin.seo.broken-links'                   => 'settings.manage',
        'admin.seo.broken-links.resolve'           => 'settings.manage',
        'admin.seo.broken-links.bulk'              => 'settings.manage',
        'admin.seo.update'                         => 'settings.manage',
    ];

    /** Marker: only the real administrator (role admin / super_admin) may use the route. */
    public const ADMIN_ONLY = '__admin_only__';

    /** Marker: any signed-in staff member may use the route (their own profile pages). */
    public const STAFF_SELF = '__staff_self__';

    /**
     * Routes not listed in ROUTE_PERMISSION_MAP, matched by route-name prefix (longest prefix wins).
     * A string is the permission for every method; [read, write] picks one by HTTP method.
     * Anything that matches nothing here is ADMIN_ONLY, so a new admin route is closed until someone opens it on purpose.
     */
    public const PREFIX_PERMISSION_MAP = [
        // Credentials, roles and system tools: administrator only
        'admin.users.quick-password-reset' => self::ADMIN_ONLY,
        'admin.users.assign-role'          => self::ADMIN_ONLY,
        'admin.users.impersonate'          => self::ADMIN_ONLY,
        'admin.users.revoke-role'          => self::ADMIN_ONLY,
        'admin.backup.'                    => self::ADMIN_ONLY,
        'admin.receipts.'                  => 'accounting.ledger_manage',
        'admin.authors.reset-password'     => self::ADMIN_ONLY,

        'admin.users.security.'            => 'security.sessions',
        'admin.users.'                     => ['users.view', 'users.manage'],
        'admin.registrations.'             => ['users.view', 'users.manage'],
        'admin.libraries.'                 => ['users.view', 'users.manage'],
        'admin.sub-admins.'                => 'roles.manage',

        'admin.dashboard.'                 => 'dashboard.view',
        'admin.settings.'                  => 'settings.manage',
        'admin.theme.'                     => 'settings.manage',
        'admin.cache.'                     => 'settings.manage',
        'admin.currencies.'                => 'settings.manage',
        'admin.translations.'              => 'settings.manage',
        'admin.communication.'             => 'settings.manage',
        'admin.accounting.settings.'       => 'settings.manage',
        'admin.media.'                     => 'marketing.banners_manage',

        'admin.author-royalties.'          => 'royalties.manage',
        'admin.author-payouts.'            => 'royalties.manage',
        'admin.author-honorariums.'        => 'editorial.honorarium',
        'admin.subscriptions.'             => ['ebooks.view', 'ebooks.manage'],

        'admin.books.destroy'              => 'catalog.delete',
        'admin.books.quick-store'          => 'catalog.create',
        'admin.books.'                     => ['catalog.view', 'catalog.edit'],
        'admin.authors.destroy'            => 'catalog.delete',
        'admin.authors.'                   => ['catalog.view', 'catalog.edit'],
        'admin.publishers.quick-payment'   => 'purchases.pay',
        'admin.publishers.send-po'         => 'purchases.manage',
        'admin.publishers.'                => ['catalog.view', 'catalog.edit'],
        'admin.products.destroy'           => 'catalog.delete',
        'admin.products.forever'           => 'catalog.delete',
        'admin.products.trash.empty'       => 'catalog.delete',
        'admin.products.categories.destroy' => 'catalog.delete',
        'admin.products.restore'           => 'catalog.delete',
        'admin.products.'                  => ['catalog.view', 'catalog.edit'],
        'admin.bundles.'                   => ['catalog.view', 'catalog.create'],
        'admin.bundles.destroy'            => 'catalog.delete',
        'admin.reviews.'                   => 'content.moderate',
        'admin.affiliates.'                => 'marketing.affiliates_manage',
        'admin.quick.'                     => 'catalog.create',

        'admin.purchases.'                 => 'purchases.manage',
        'admin.production.'                => ['catalog.view', 'catalog.stock_update'],
        'admin.pos.'                       => 'pos.operate',
        'admin.pos.stalls.'                => 'catalog.stock_update',
        'admin.consignments.'              => ['catalog.view', 'catalog.stock_update'],
        'admin.price-tiers.'               => ['accounting.view', 'accounting.ledger_manage'],
        'admin.stock-alerts.'              => ['catalog.view', 'catalog.stock_update'],
        'admin.payments.'                  => 'orders.manage',
        'admin.book-requests.'             => ['support.view', 'support.reply'],

        'admin.accounting.employees.'      => ['staff.view', 'staff.manage'],
        'admin.accounting.salary.'         => 'accounting.salary_disburse',
        'admin.accounting.tax-vat-deductions.' => 'accounting.reports',
        'admin.accounting.'                => ['accounting.view', 'accounting.ledger_manage'],
        'admin.reports.'                   => 'accounting.reports',

        'admin.genres.'                    => ['catalog.view', 'catalog.edit'],
        'admin.blog-categories'            => 'editorial.view',
        'admin.blog.'                      => 'editorial.publish',
        'admin.content.'                   => ['editorial.view', 'editorial.publish'],
        'admin.moderation'                 => 'content.moderate',

        'admin.event-campaigns.broadcast-sms' => 'support.broadcast',
        'admin.event-campaigns.'           => ['users.view', 'users.manage'],
        'admin.sms.'                       => 'support.broadcast',
        'admin.sms.restrictions.'          => 'settings.manage',   // blocking or releasing a number changes who can receive OTP

        'admin.profile'                    => self::STAFF_SELF,
    ];

    /** The shop's online orders and payments are the office's, whatever the seller role was given before. */
    private const NOT_FOR_SELLERS = ['admin.ecommerce-orders', 'admin.ecommerce-orders.*', 'admin.orders', 'admin.orders.*', 'admin.gateway-reports', 'admin.gateway-reports.*', 'admin.payments.*', 'admin.dashboard.*'];

    public static function shutToSeller(User $user, ?string $routeName): bool
    {
        return $user->role === User::ROLE_SELLER && $routeName && \Illuminate\Support\Str::is(self::NOT_FOR_SELLERS, $routeName);
    }

    /** Permission a route needs: exact map, then prefix map, otherwise ADMIN_ONLY. */
    public static function permissionFor(?string $routeName, string $method): string
    {
        if ($routeName === null || $routeName === '') {
            return self::ADMIN_ONLY;
        }
        if (isset(self::ROUTE_PERMISSION_MAP[$routeName])) {
            return self::ROUTE_PERMISSION_MAP[$routeName];
        }

        $best = null;
        foreach (self::PREFIX_PERMISSION_MAP as $prefix => $perm) {
            if (str_starts_with($routeName, $prefix) && ($best === null || strlen($prefix) > strlen($best))) {
                $best = $prefix;
            }
        }
        if ($best === null) {
            return self::ADMIN_ONLY;
        }

        $perm = self::PREFIX_PERMISSION_MAP[$best];
        if (is_array($perm)) {
            return in_array(strtoupper($method), ['GET', 'HEAD', 'OPTIONS'], true) ? $perm[0] : $perm[1];
        }

        return $perm;
    }

    /**
     * The shared content editor (admin.content.{action} for /admin/content/{type}) edits books and e-books too:
     * those types need the catalog / e-book permission, not the editorial one. Null = keep the editorial rule.
     */
    public static function contentPermission(?string $routeName, ?string $type): ?string
    {
        if (! $routeName || ! str_starts_with($routeName, 'admin.content.')) {
            return null;
        }
        $action = substr($routeName, strlen('admin.content.'));
        if (in_array($type, ['books', 'authors', 'publishers', 'categories'], true)) {
            return match ($action) {
                'create', 'store' => 'catalog.create',
                'destroy'         => 'catalog.delete',
                'show'            => 'catalog.view',
                default           => 'catalog.edit',
            };
        }
        if ($type === 'ebooks') {
            return $action === 'show' ? 'ebooks.view' : 'ebooks.manage';
        }

        return null;
    }

    /**
     * Would this user get past the permission check when opening the route (GET)? For menus and quick links,
     * so they only show what opens; follows the same rules as handle() for the admin area.
     */
    public static function canOpen(?User $user, string $routeName, array $params = []): bool
    {
        if (! $user) {
            return false;
        }
        if ($user->isAdmin()) {
            return true;
        }
        if (self::shutToSeller($user, $routeName)) {
            return false;
        }
        if ($content = self::contentPermission($routeName, $params['type'] ?? null)) {
            return $user->hasPermission($content);
        }
        if (str_starts_with($routeName, 'admin.inventory.')) {
            return $user->hasPermission('catalog.view');
        }
        $perm = str_starts_with($routeName, 'admin.')
            ? self::permissionFor($routeName, 'GET')
            : (self::ROUTE_PERMISSION_MAP[$routeName] ?? null);
        if ($perm === self::ADMIN_ONLY) {
            return false;
        }
        if ($perm === null || $perm === self::STAFF_SELF) {
            return true;
        }
        foreach (explode('|', $perm) as $p) {
            if ($user->hasPermission($p)) {
                return true;
            }
        }

        return false;
    }

    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (!$user) {
            return redirect()->route('login');
        }

        // 1. Account Active Check
        if (!$user->is_active) {
            auth()->logout();
            return redirect()->route('login')->withErrors([
                'email' => 'আপনার অ্যাকাউন্টটি নিষ্ক্রিয় করা হয়েছে। বিস্তারিত জানতে অ্যাডমিনের সাথে যোগাযোগ করুন।'
            ]);
        }

        // 1.1 Pending Approval Check for Special Portals (author, seller, publisher)
        if (in_array($user->role, ['author', 'seller', 'publisher'], true) && $user->reg_status !== 'approved') {
            $portalRoles = ['author', 'seller', 'publisher', 'sub_admin'];
            $isAccessingSpecialPortal = false;
            foreach ($roles as $r) {
                if (in_array($r, $portalRoles, true)) {
                    $isAccessingSpecialPortal = true;
                    break;
                }
            }

            if ($isAccessingSpecialPortal) {
                $roleLabels = [
                    'author'    => 'লেখক (Author)',
                    'publisher' => 'প্রকাশক (Publisher)',
                    'seller'    => 'সেলার (Seller)',
                ];
                $roleLabel = $roleLabels[$user->role] ?? 'বিশেষ';
                
                return redirect()->route('my-account')->with('warning', "আপনার {$roleLabel} অ্যাকাউন্টটি বর্তমানে অ্যাডমিনের অনুমোদনের অপেক্ষায় রয়েছে (Pending Approval)। অ্যাডমিন অনুমোদন দিলে আপনার বিশেষায়িত স্টুডিও পোর্টালটি সক্রিয় হবে। ইতিমধ্যে আপনি সাধারণ গ্রাহক হিসেবে কেনাকাটা ও অ্যাকাউন্ট ব্যবহার করতে পারেন।");
            }
        }

        // 2. IP Whitelist Check (if configured for staff)
        if (!empty($user->ip_whitelist)) {
            $allowedIps = array_filter(array_map('trim', explode(',', $user->ip_whitelist)));
            $clientIp = $request->ip();
            if (!empty($allowedIps) && !in_array($clientIp, $allowedIps, true) && !in_array('*', $allowedIps, true)) {
                auth()->logout();
                return redirect()->route('login')->withErrors([
                    'email' => "আপনার বর্তমান আইপি ({$clientIp}) থেকে প্রবেশের অনুমতি নেই। সিকিউরিটি রেস্ট্রিকশন সক্রিয় রয়েছে।"
                ]);
            }
        }

        // 3. Super Admin bypass — Full unrestricted access
        if ($user->isAdmin()) {
            return $next($request);
        }

        // 4. Role Membership Evaluation (including dynamic subordinate staff roles)
        $isAdminRouteGroup = in_array(User::ROLE_ADMIN, $roles, true);
        $isSubAdminRouteGroup = in_array(User::ROLE_SUB_ADMIN, $roles, true);
        
        $hasRoleAccess = in_array($user->role, $roles, true);

        // Subordinate administrative staff (custom roles, sub-admins, departmental staff)
        $isAdministrativeStaff = $user->custom_role_id !== null || in_array($user->role, [
            User::ROLE_SUB_ADMIN,
            'operations_manager',
            'chief_editor',
            'digital_marketer',
            'tech_admin',
            'finance_controller',
            'support_agent',
            User::ROLE_SELLER,
        ], true);

        if ($isAdminRouteGroup && $isAdministrativeStaff) {
            $hasRoleAccess = true;
        }

        if (!$hasRoleAccess) {
            abort(403, 'আপনার এই পোর্টালে প্রবেশের অনুমতি নেই।');
        }

        // 5. Dynamic Granular Permission Check for Current Route
        //    Deny by default: on admin route groups every route needs an explicit permission (exact map,
        //    then prefix map). A route nobody mapped is reserved for the administrator.
        $routeName = $request->route()?->getName();
        // the office's dashboard shows every sale and order of the site; a seller has a dashboard of their own
        if ($routeName === 'admin.dashboard' && $user->role === User::ROLE_SELLER && !$request->expectsJson()) {
            return redirect()->route('subadmin.dashboard');
        }
        if (self::shutToSeller($user, $routeName)) {
            abort(403, 'সাইটের অর্ডার ও পেমেন্ট শুধু অফিস দেখে।');
        }
        $isInventoryRoute = $routeName && (str_starts_with($routeName, 'admin.inventory.') || str_starts_with($routeName, 'inventory.'));

        // "Strict" = a group reserved for administrators (role:admin alone). Shared groups such as the seller
        // portal (role:sub_admin,seller,admin) keep their own per-route rules.
        $isStrictAdminGroup = $roles === [User::ROLE_ADMIN];

        if ($isStrictAdminGroup && !$isInventoryRoute) {
            $requiredPermission = self::permissionFor($routeName, $request->method());

            if ($requiredPermission === self::ADMIN_ONLY) {
                if ($request->expectsJson()) {
                    return response()->json(['success' => false, 'message' => 'এই কাজটি শুধু মূল অ্যাডমিন করতে পারেন।'], 403);
                }
                abort(403, 'এই কাজটি শুধু মূল অ্যাডমিন করতে পারেন।');
            }
            if ($requiredPermission === self::STAFF_SELF) {
                $requiredPermission = null;
            }
            if (str_starts_with((string) $routeName, 'admin.content.')) {
                try {
                    $typeParam = $request->route('type');
                } catch (\LogicException) {
                    $typeParam = null;   // route not bound yet
                }
                if ($content = self::contentPermission($routeName, is_string($typeParam) ? $typeParam : null)) {
                    $requiredPermission = $content;
                }
            }
        } else {
            $requiredPermission = ($routeName && isset(self::ROUTE_PERMISSION_MAP[$routeName])) ? self::ROUTE_PERMISSION_MAP[$routeName] : null;
        }

        if ($requiredPermission !== null) {
            // "a|b": either permission opens the route
            $allowed = false;
            foreach (explode('|', $requiredPermission) as $perm) {
                if ($user->hasPermission($perm)) { $allowed = true; break; }
            }
            if (!$allowed) {
                if ($request->expectsJson()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'অনুমতি নেই: অ্যাডমিন আপনার রোলে এই অ্যাকশন বা ফিচারের অনুমতি বন্ধ রেখেছেন।',
                    ], 403);
                }

                abort(403, "অ্যাক্সেস সংরক্ষিত: অ্যাডমিন আপনার রোলে '{$requiredPermission}' পারমিশনটি বন্ধ রেখেছেন। এই কাজের জন্য অ্যাডমিনের অনুমতি প্রয়োজন।");
            }
        }

        // 6. Inventory module routes (admin.inventory.* and inventory.* API) are not individually mapped:
        //    reads need catalog.view, anything that changes stock needs catalog.stock_update.
        if ($routeName && (str_starts_with($routeName, 'admin.inventory.') || str_starts_with($routeName, 'inventory.'))) {
            $required = $request->isMethodSafe() ? 'catalog.view' : 'catalog.stock_update';
            if (!$user->hasPermission($required)) {
                if ($request->expectsJson()) {
                    return response()->json(['success' => false, 'message' => 'অনুমতি নেই।'], 403);
                }
                abort(403, "অ্যাক্সেস সংরক্ষিত: '{$required}' পারমিশন প্রয়োজন।");
            }
        }

        return self::hideForbiddenLinks($next($request), $user);
    }

    /**
     * Staff pages link to many admin pages (dashboard cards, quick links, profile tools). A link the user
     * cannot open is turned off here, in one place, instead of in every view: no href, greyed, with a tooltip.
     */
    private static function hideForbiddenLinks($response, User $user)
    {
        if (! $response instanceof \Illuminate\Http\Response || ! str_contains((string) $response->headers->get('Content-Type'), 'text/html')) {
            return $response;
        }
        $html = (string) $response->getContent();
        $base = rtrim(url('/'), '/');
        $routes = app('router')->getRoutes();
        $memo = [];
        $html = preg_replace_callback('#<a\b([^>]*?)\shref="((?:' . preg_quote($base, '#') . ')?/(?:admin|seller)(?:/[^"]*)?)"#i', function ($m) use ($routes, $user, &$memo, $base) {
            $url = html_entity_decode($m[2]);
            $path = parse_url($url, PHP_URL_PATH) ?: '/';
            if (! isset($memo[$path])) {
                try {
                    $route = $routes->match(\Illuminate\Http\Request::create($path, 'GET'));
                    $memo[$path] = self::canOpen($user, (string) $route->getName(), $route->parameters());
                } catch (\Throwable $e) {
                    $memo[$path] = true;   // not a page we know: leave it alone
                }
            }
            if ($memo[$path]) {
                return $m[0];
            }

            return '<a' . $m[1] . ' aria-disabled="true" data-no-access tabindex="-1" title="আপনার এই পেজের অনুমতি নেই"';
        }, $html);
        if (is_string($html)) {
            $response->setContent($html);
        }

        return $response;
    }
}
