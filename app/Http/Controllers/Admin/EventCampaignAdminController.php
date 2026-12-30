<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EventCampaign;
use App\Models\EventRegistration;
use App\Models\User;
use App\Support\BangladeshGeo;
use App\Support\Bn;
use App\Support\CampaignAnalysis;
use App\Support\CampaignFiles;
use App\Support\CampaignFilter;
use App\Support\CampaignSms;
use App\Support\Csv;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class EventCampaignAdminController extends Controller
{
    use \App\Http\Controllers\Concerns\HasControllerUtilities;

    private const COLOR = 'regex:/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})$/';

    private const MESSAGES = [
        'title.required'    => 'ক্যাম্পেইনের নাম লিখুন।',
        'slug.required'     => 'পাতার ঠিকানা লিখুন।',
        'slug.unique'       => 'এই ঠিকানাটি অন্য ক্যাম্পেইনে আছে। অন্য একটি দিন।',
        'slug.alpha_dash'   => 'ঠিকানায় শুধু ইংরেজি অক্ষর, সংখ্যা আর হাইফেন দিন।',
        'fee_amount.*'      => 'ফি শূন্য বা তার বেশি সংখ্যা হবে।',
        'min_donation.*'    => 'সর্বনিম্ন অনুদান শূন্য বা তার বেশি সংখ্যা হবে।',
        'ends_at.after_or_equal' => 'শেষ তারিখ শুরুর তারিখের আগে হতে পারে না।',
        'ends_at.date'      => 'শেষ তারিখটি ঠিক নয়।',
        'starts_at.date'    => 'শুরুর তারিখটি ঠিক নয়।',
        'max_participants.*' => 'আসনসংখ্যা ১ বা তার বেশি পূর্ণসংখ্যা হবে।',
        'redirect_url.url'  => 'লিংকটি https:// দিয়ে শুরু করে পুরো লিখুন।',
        'contact_email.email' => 'ই-মেইল ঠিকানাটি ঠিক নয়।',
        '*.regex'           => 'রং #1d4ed8 এই ধরনে দিন।',
        'number_prefix.regex' => 'নম্বরের শুরুতে শুধু ইংরেজি অক্ষর ও সংখ্যা দিন (সর্বোচ্চ ১২টি)।',
        'banner_image.max'  => 'ব্যানার ৬ MB-র বেশি হতে পারে না।',
        'banner_image.uploaded' => 'ব্যানার আপলোড হয়নি, ফাইলটি বড়। ছোট ছবি দিন।',
        'banner_image.*'    => 'ব্যানারে JPG, PNG, WebP বা AVIF ছবি দিন।',
        'form_logo_image.max' => 'লোগো ৮ MB-র বেশি হতে পারে না।',
        'form_logo_image.uploaded' => 'লোগো আপলোড হয়নি, ফাইলটি বড়। ছোট ছবি দিন।',
        'logo_image.max'    => 'লোগো ৮ MB-র বেশি হতে পারে না।',
        'logo_image.uploaded' => 'লোগো আপলোড হয়নি, ফাইলটি বড়। ছোট ছবি দিন।',
        '*.mimes'           => 'এই ধরনের ফাইল নেওয়া যায় না। JPG, PNG, WebP বা SVG দিন।',
        '*.max'             => 'লেখা বা ফাইলটি বেশি বড়।',
        '*.in'              => 'তালিকা থেকে একটি বেছে নিন।',
    ];

    /** An address must not open another page of the site; a campaign keeping its own address is never stopped. */
    private function freeSlug(?EventCampaign $campaign = null): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($campaign) {
            $slug = strtolower(trim((string) $value));
            if ($campaign && $slug === strtolower((string) $campaign->slug)) {
                return;
            }
            if ($why = EventCampaign::slugProblem($slug)) {
                $fail($why);
            }
        };
    }

    private function wantsJson(Request $request): bool
    {
        return $request->wantsJson() || $request->ajax();
    }

    /** The same answer as JSON for the page's buttons, or a message on the page. */
    private function reply(Request $request, string $message, array $data = [], bool $ok = true, int $status = 422)
    {
        if ($this->wantsJson($request)) {
            return response()->json(['success' => $ok, 'message' => $message] + $data, $ok ? 200 : $status);
        }

        return $ok ? back()->with('success', $message) : back()->withInput()->with('error', $message);
    }

    /**
     * Display list of all Event Campaigns and Registrations.
     */
    public function index(Request $request)
    {
        $campaignsQuery = EventCampaign::withCount([
            'registrations',
            'registrations as confirmed_registrations_count' => function ($q) {
                $q->whereIn('status', CampaignFilter::APPROVED);
            },
            'registrations as pending_registrations_count' => function ($q) {
                $q->where('status', 'pending');
            }
        ])->latest();

        if ($request->filled('search')) {
            $s = trim($request->search);
            $campaignsQuery->where(function ($q) use ($s) {
                foreach (['title', 'slug', 'badge_text'] as $column) {
                    CampaignFilter::contains($q, $column, $s);
                }
            });
        }

        if ($request->filled('type')) {
            $campaignsQuery->where('type', $request->type);
        }

        if ($request->filled('status')) {
            if ($request->status === 'active') {
                $campaignsQuery->where('is_active', true)
                    ->where(fn($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()));
            } elseif ($request->status === 'inactive') {
                $campaignsQuery->where('is_active', false);
            } elseif ($request->status === 'expired') {
                $campaignsQuery->whereNotNull('ends_at')->where('ends_at', '<', now());
            }
        }

        $campaigns = $campaignsQuery->paginate(15)->withQueryString();

        // Stats summary
        $totalCampaigns = EventCampaign::count();
        $activeCampaigns = EventCampaign::where('is_active', true)->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()))->count();
        $totalRegistrations = EventRegistration::count();
        $totalCollected = EventRegistration::where('payment_status', 'verified')->sum('amount_paid');

        return view('admin.event_campaigns.index', compact(
            'campaigns',
            'totalCampaigns',
            'activeCampaigns',
            'totalRegistrations',
            'totalCollected'
        ));
    }

    /**
     * Dedicated direct entry for "পাঠাগার নিবন্ধন (বাৎসরিক বিনামূল্যে বই বিতরণ কর্মসূচি)".
     */
    public function pathagar(Request $request)
    {
        return redirect()->route('admin.libraries.index');
    }

    /**
     * Show form to create new Event Campaign.
     */
    public function create()
    {
        return view('admin.event_campaigns.create');
    }

    /**
     * Store a newly created Event Campaign.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'title'                => 'required|string|max:255',
            'slug'                 => ['required', 'string', 'max:100', 'alpha_dash:ascii', 'unique:event_campaigns,slug', $this->freeSlug()],
            'type'                 => 'required|string|in:event,donation,scholarship,competition,workshop,library,book_grant,writer',
            'badge_text'           => 'nullable|string|max:50',
            'short_description'    => 'nullable|string|max:500',
            'description'          => 'nullable|string',
            'banner_image'         => 'nullable|image|mimes:jpeg,png,jpg,webp,avif|max:6144',
            'theme_color'          => 'nullable|string|max:30',
            'has_fee_or_donation'  => 'nullable|boolean',
            'fee_amount'           => 'nullable|numeric|min:0',
            'is_donation_flexible' => 'nullable|boolean',
            'min_donation'         => 'nullable|numeric|min:0',
            'payment_methods'      => 'nullable|string',
            'payment_instructions' => 'nullable|string|max:2000',
            'starts_at'            => 'nullable|date',
            'ends_at'              => 'nullable|date|after_or_equal:starts_at',
            'max_participants'     => 'nullable|integer|min:1',
            'is_active'            => 'nullable|boolean',
            'success_message'      => 'nullable|string|max:500',
            'redirect_url'         => 'nullable|url|max:255',
            'contact_phone'        => 'nullable|string|max:30',
            'contact_email'        => 'nullable|email|max:100',
            'custom_fields_json'   => 'nullable|string',
            'form_settings_json'   => 'nullable|string',
        ], self::MESSAGES);

        if ($request->hasFile('banner_image')) {
            $validated['banner_image'] = CampaignFiles::store($request->file('banner_image'), 'campaigns');
        }

        $validated['has_fee_or_donation'] = !empty($request->has_fee_or_donation);
        $validated['is_donation_flexible'] = !empty($request->is_donation_flexible);
        $validated['is_active'] = $request->has('is_active') ? (bool) $request->is_active : true;
        $validated['slug'] = strtolower(trim($validated['slug']));
        $validated['theme_color'] = ($validated['theme_color'] ?? null) ?: '#0284c7';

        if (!empty($request->custom_fields_json)) {
            $fields = json_decode($request->custom_fields_json, true);
            $validated['custom_fields'] = is_array($fields) ? $fields : [];
        } else {
            $validated['custom_fields'] = [];
        }

        if (!empty($request->form_settings_json)) {
            $fSettings = json_decode($request->form_settings_json, true);
            $validated['form_settings'] = is_array($fSettings) ? $fSettings : [];
        }

        $campaign = EventCampaign::create($validated);

        return redirect()->route('admin.event-campaigns.show', $campaign->id)
            ->with('success', "'{$campaign->title}' তৈরি হয়েছে।");
    }

    /**
     * Show single campaign details and list of registered participants.
     */
    public function show(Request $request, EventCampaign $campaign)
    {
        $campaign->loadCount('registrations');

        $analysis = CampaignAnalysis::for($campaign);
        $counts = CampaignAnalysis::counts($campaign);

        // a district outside the chosen division would show nobody: the division wins
        [, $district] = CampaignFilter::place((string) $request->query('division'), (string) $request->query('district'));
        if ($district === '' && $request->filled('district')) {
            $request->offsetUnset('district');
            $request->query->remove('district');
        }
        $regQuery = CampaignFilter::apply($campaign->registrations()->with('user'), $request, ['conflicts' => $analysis['conflictIds']]);

        $sort = (string) $request->input('sort', 'latest');
        $totalRegistrations = $counts['total'];
        $pendingCount = $counts['pending'];
        $selectedCount = $counts['confirmed'];
        $activeFilters = array_diff_key(CampaignFilter::query($request), ['sort' => 1]);

        $perPage = (int) $request->input('per_page', $campaign->table_settings['per_page'] ?? 25);
        if (!in_array($perPage, [10, 25, 50, 100, 250], true)) {
            $perPage = 25;
        }

        $registrations = $regQuery->paginate($perPage)->withQueryString();

        // typing in the search box asks for the rows only
        if ($request->boolean('rows') && $request->ajax()) {
            return response()->json([
                'rows'  => view('admin.event_campaigns.partials.rows', compact('campaign', 'registrations', 'perPage') + ['conflictMap' => $analysis['conflictMap']])->render(),
                'pager' => (string) $registrations->links(),
                'total' => $registrations->total(),
                'counts' => array_map([Bn::class, 'num'], $counts + ['conflicts' => $analysis['totalConflictCount'], 'geo' => $analysis['geoConflictCount'], 'phone' => $analysis['phoneConflictCount'], 'littlemag' => $analysis['totalLittleMagCount'], 'shown' => $registrations->total()]),
            ]);
        }

        return view('admin.event_campaigns.show', compact(
            'campaign', 'registrations', 'counts', 'totalRegistrations', 'pendingCount', 'selectedCount', 'perPage', 'sort', 'activeFilters'
        ) + \Illuminate\Support\Arr::except($analysis, ['conflictIds']));
    }

    /** One person's windows (details, edit, message, marks): fetched when a button in the row is pressed. */
    public function registrationDialogs(EventRegistration $registration)
    {
        $registration->load('campaign', 'user');
        abort_unless($registration->campaign, 404);
        $conflicts = CampaignAnalysis::for($registration->campaign)['conflictMap'];

        return response()->view('admin.event_campaigns.partials.dialogs', [
            'campaign' => $registration->campaign, 'reg' => $registration, 'conflict' => $conflicts[$registration->id] ?? null,
        ])->header('Cache-Control', 'no-store');
    }

    /** The place list, the little magazine list, the form studio and the card designer: each fetched when it is opened. */
    public function tab(Request $request, EventCampaign $campaign, string $tab)
    {
        if (in_array($tab, ['form', 'card'], true)) {
            abort_unless($request->user()?->hasPermission('users.manage'), 403);

            return response()->view('admin.event_campaigns.partials.' . ($tab === 'form' ? 'form_studio' : 'card_design'), compact('campaign'))->header('Cache-Control', 'no-store');
        }
        $campaign->loadCount('registrations');
        $analysis = CampaignAnalysis::for($campaign);
        $data = compact('campaign') + \Illuminate\Support\Arr::except($analysis, ['conflictIds'])
            + ['totalRegistrations' => $campaign->registrations_count, 'pendingCount' => CampaignAnalysis::counts($campaign)['pending'], 'selectedCount' => CampaignAnalysis::counts($campaign)['confirmed']];

        return response()->view(...($tab === 'geo'
            ? ['admin.event_campaigns.partials.geo_database', $data + ['geoDatabase' => CampaignAnalysis::geoList($campaign)]]
            : ['admin.event_campaigns.partials.littlemag_directory', $data + ['littleMagList' => CampaignAnalysis::littleMags($campaign)]]
        ))->header('Cache-Control', 'no-store');
    }

    /**
     * Show form to edit Event Campaign.
     */
    public function edit(EventCampaign $campaign)
    {
        return view('admin.event_campaigns.edit', compact('campaign'));
    }

    /**
     * Update Event Campaign.
     */
    public function update(Request $request, EventCampaign $campaign)
    {
        $validated = $request->validate([
            'title'                => 'required|string|max:255',
            'slug'                 => ['required', 'string', 'max:100', 'alpha_dash:ascii', 'unique:event_campaigns,slug,' . $campaign->id, $this->freeSlug($campaign)],
            'type'                 => 'required|string|in:event,donation,scholarship,competition,workshop,library,book_grant,writer',
            'badge_text'           => 'nullable|string|max:50',
            'short_description'    => 'nullable|string|max:500',
            'description'          => 'nullable|string',
            'banner_image'         => 'nullable|image|mimes:jpeg,png,jpg,webp,avif|max:6144',
            'theme_color'          => 'nullable|string|max:30',
            'has_fee_or_donation'  => 'nullable|boolean',
            'fee_amount'           => 'nullable|numeric|min:0',
            'is_donation_flexible' => 'nullable|boolean',
            'min_donation'         => 'nullable|numeric|min:0',
            'payment_methods'      => 'nullable|string',
            'payment_instructions' => 'nullable|string|max:2000',
            'starts_at'            => 'nullable|date',
            'ends_at'              => 'nullable|date|after_or_equal:starts_at',
            'max_participants'     => 'nullable|integer|min:1',
            'is_active'            => 'nullable|boolean',
            'success_message'      => 'nullable|string|max:500',
            'redirect_url'         => 'nullable|url|max:255',
            'contact_phone'        => 'nullable|string|max:30',
            'contact_email'        => 'nullable|email|max:100',
            'custom_fields_json'   => 'nullable|string',
            'form_settings_json'   => 'nullable|string',
            'remove_banner'        => 'nullable|boolean',
            'sch_title'            => 'nullable|string|max:80',
            'sch_heading'          => 'nullable|string|max:60',
            'sch_session'          => 'nullable|string|max:60',
            'sch_logo_side'        => 'nullable|in:left,center,hidden',
            'number_prefix'        => ['nullable', 'regex:/^[A-Za-z0-9]{1,12}$/'],
            'form_logo_image'      => 'nullable|file|mimes:jpeg,png,jpg,webp,svg,gif,bmp|max:8192',
        ], self::MESSAGES);
        $drop = [];   // replaced files, removed only after the campaign is saved

        if ($request->hasFile('banner_image')) {
            $validated['banner_image'] = CampaignFiles::store($request->file('banner_image'), 'campaigns');
            $drop[] = $campaign->banner_image;
        } elseif ($request->boolean('remove_banner')) {
            $validated['banner_image'] = null;
            $drop[] = $campaign->banner_image;
        }
        unset($validated['remove_banner'], $validated['form_logo_image'], $validated['sch_title'], $validated['sch_heading'], $validated['sch_session'], $validated['sch_logo_side'], $validated['number_prefix']);

        $validated['has_fee_or_donation'] = !empty($request->has_fee_or_donation);
        $validated['is_donation_flexible'] = !empty($request->is_donation_flexible);
        $validated['is_active'] = $request->has('is_active') ? (bool) $request->is_active : true;
        $campaign->moveTo($validated['slug']);   // an old address keeps opening this campaign
        unset($validated['slug']);
        $validated['theme_color'] = ($validated['theme_color'] ?? null) ?: '#0284c7';

        if ($request->has('custom_fields_json')) {
            $fields = json_decode($request->custom_fields_json, true);
            $validated['custom_fields'] = is_array($fields) ? $fields : [];
        }

        $fSettings = $campaign->form_settings ?: [];
        if ($request->has('form_settings_json')) {
            $decoded = json_decode($request->form_settings_json, true);
            if (is_array($decoded)) {
                // The logo file path is owned by the server. The page's copy can be stale (e.g. the logo was
                // changed from the campaign page meanwhile) and would point at a deleted file.
                unset($decoded['logo_image'], $decoded['logo_url'], $decoded['old_slugs'], $decoded['card_design']);
                $fSettings = array_merge($fSettings, $decoded);
            }
        }

        // Form logo handling from edit page
        if ($request->boolean('remove_form_logo')) {
            array_push($drop, $fSettings['logo_image'] ?? null, $fSettings['logo_url'] ?? null);
            unset($fSettings['logo_image'], $fSettings['logo_url']);
        } elseif ($request->hasFile('form_logo_image')) {
            $newLogo = CampaignFiles::store($request->file('form_logo_image'), 'campaigns/logos');
            array_push($drop, $fSettings['logo_image'] ?? null, $fSettings['logo_url'] ?? null);
            unset($fSettings['logo_url']);
            $fSettings['logo_image'] = $newLogo;
        }

        // scholarship header & number prefix (kept only when filled; empty falls back to the defaults)
        foreach (['sch_title', 'sch_heading', 'sch_session', 'sch_logo_side', 'number_prefix'] as $schKey) {
            if ($request->has($schKey)) {
                $v = trim((string) $request->input($schKey));
                if ($v === '') { unset($fSettings[$schKey]); } else { $fSettings[$schKey] = $v; }
            }
        }

        if ($request->filled('form_logo_size')) {
            $size = (int) $request->form_logo_size;
            if ($size !== $campaign->logoLook()['height']) {   // untouched slider: keep the width and height set in the studio
                $fSettings['logo_width'] = max(EventCampaign::LOGO_MIN, min(EventCampaign::LOGO_MAX_WIDTH, $size));
                $fSettings['logo_height'] = max(EventCampaign::LOGO_MIN, min(EventCampaign::LOGO_MAX_HEIGHT, $size));
                $fSettings['logo_size'] = $fSettings['logo_height'];
            }
        }
        if ($request->has('form_venue')) {
            $fSettings['form_venue'] = trim($request->input('form_venue'));
        }
        if ($request->has('form_date')) {
            $fSettings['form_date'] = trim($request->input('form_date'));
        }
        if ($request->has('form_org')) {
            $fSettings['form_org'] = trim($request->input('form_org'));
        }
        if ($request->has('form_copy_tag')) {
            $fSettings['form_copy_tag'] = trim($request->input('form_copy_tag'));
        }

        $validated['form_settings'] = $fSettings;

        $campaign->update($validated);
        array_map([CampaignFiles::class, 'drop'], $drop);

        return redirect()->route('admin.event-campaigns.show', $campaign->id)
            ->with('success', 'ক্যাম্পেইন সংরক্ষণ করা হয়েছে।');
    }

    /**
     * Quick Title & Badge update via AJAX or Form submit.
     */
    public function updateTitle(Request $request, EventCampaign $campaign)
    {
        $validated = $request->validate([
            'title'      => 'required|string|max:255',
            'badge_text' => 'nullable|string|max:50',
            'slug'       => ['nullable', 'string', 'max:100', 'alpha_dash:ascii', 'unique:event_campaigns,slug,' . $campaign->id, $this->freeSlug($campaign)],
        ], self::MESSAGES);

        $campaign->title = trim($validated['title']);
        if ($request->has('badge_text')) {
            $campaign->badge_text = $validated['badge_text'];
        }
        if (!empty($validated['slug'])) {
            $campaign->moveTo($validated['slug']);
        }
        $campaign->save();

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success'    => true,
                'title'      => $campaign->title,
                'badge_text' => $campaign->badge_text,
                'slug'       => $campaign->slug,
                'public_url' => $campaign->public_url,
                'message'    => 'নাম সংরক্ষণ করা হয়েছে।',
            ]);
        }

        return back()->with('success', 'নাম সংরক্ষণ করা হয়েছে।');
    }

    /**
     * Save table customization settings (visible columns, per-page, density).
     */
    public function updateTableSettings(Request $request, EventCampaign $campaign)
    {
        $settings = [
            'columns'  => is_array($request->columns) ? $request->columns : [],
            'per_page' => in_array((int)$request->per_page, [10, 25, 50, 100, 250], true) ? (int)$request->per_page : 25,
            'density'  => in_array($request->density, ['compact', 'standard', 'spacious'], true) ? $request->density : 'standard',
        ];

        $campaign->table_settings = $settings;
        $campaign->save();

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success'        => true,
                'table_settings' => $campaign->table_settings,
                'message'        => 'তালিকার সাজ সংরক্ষণ করা হয়েছে।',
            ]);
        }

        return back()->with('success', 'তালিকার সাজ সংরক্ষণ করা হয়েছে।');
    }

    /**
     * Toggle Active/Inactive status via AJAX or POST.
     */
    public function toggleStatus(Request $request, EventCampaign $campaign)
    {
        $campaign->is_active = $request->has('is_active') ? $request->boolean('is_active') : !$campaign->is_active;
        $campaign->save();
        $said = $campaign->is_active ? 'নিবন্ধন চালু হয়েছে।' : 'নিবন্ধন বন্ধ হয়েছে।';

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success'   => true,
                'is_active' => (bool) $campaign->is_active,
                'message'   => $said,
            ]);
        }

        return back()->with('success', $said);
    }

    /**
     * Duplicate/Clone an existing Campaign with all its settings.
     */
    public function clone(EventCampaign $campaign)
    {
        $newSlug = $campaign->slug . '-copy';
        $counter = 1;
        while (EventCampaign::withTrashed()->where('slug', $newSlug)->exists()) {
            $newSlug = $campaign->slug . '-copy-' . (++$counter);
        }

        $clone = $campaign->replicate();
        $clone->title = $campaign->title . ' (কপি)';
        $clone->slug = $newSlug;
        $clone->is_active = false; // cloned starts as inactive
        // the copy gets its own picture files, so changing or deleting one campaign's logo never touches the other
        $clone->banner_image = CampaignFiles::copy($campaign->banner_image);
        $fs = is_array($campaign->form_settings) ? $campaign->form_settings : [];
        unset($fs['old_slugs']);
        foreach (['logo_image', 'logo_url'] as $key) {
            if (!empty($fs[$key])) {
                $fs[$key] = CampaignFiles::copy($fs[$key]);
            }
        }
        foreach (['bg_image', 'logo_image', 'event_logo_image'] as $key) {
            if (!empty($fs['card_design'][$key])) {
                $fs['card_design'][$key] = CampaignFiles::copy($fs['card_design'][$key]);
            }
        }
        $clone->form_settings = $fs;
        $clone->created_at = now();
        $clone->updated_at = now();
        $clone->save();

        return redirect()->route('admin.event-campaigns.edit', $clone->id)
            ->with('success', "'{$clone->title}' নামে কপি হয়েছে। দেখে নিয়ে চালু করুন।");
    }

    /**
     * Delete an Event Campaign.
     * Note: Users who registered remain intact in users table as registered customers!
     */
    public function destroy(Request $request, EventCampaign $campaign)
    {
        $title = $campaign->title;
        $count = $campaign->registrations()->count();
        if ($count > 0 && trim(Bn::latin($request->input('confirm_count'))) !== (string) $count) {
            return back()->with('error', "'{$title}'-এ " . Bn::num($count) . 'টি নিবন্ধন আছে। মুছতে হলে নিশ্চিত করার ঘরে নিবন্ধনের সংখ্যাটি লিখুন।');
        }
        $campaign->delete();

        return redirect()->route('admin.event-campaigns.index')
            ->with('success', "'{$title}' মুছে ফেলা হয়েছে। নিবন্ধিত মানুষের অ্যাকাউন্ট আগের মতোই আছে।");
    }

    /**
     * Store new participant registration manually created by Admin.
     */
    public function storeRegistration(Request $request, EventCampaign $campaign)
    {
        $validated = $request->validate([
            'name'                 => 'required|string|max:255',
            'phone'                => 'required|string|max:30',
            'country_code'         => 'nullable|string|max:10',
            'email'                => 'nullable|email|max:255',
            'division'             => 'nullable|string|max:100',
            'district'             => 'nullable|string|max:100',
            'thana'                => 'nullable|string|max:100',
            'post_office'          => 'nullable|string|max:100',
            'address'              => 'nullable|string|max:500',
            'institution_or_org'   => 'nullable|string|max:255',
            'designation_or_class' => 'nullable|string|max:255',
            'author_category'      => 'nullable|string|max:255',
            'author_categories'    => 'nullable|array',
            'art_medium'           => 'nullable|string|max:255',
            'organization_name'    => 'nullable|string|max:255',
            'published_books_count'=> 'nullable|string|max:255',
            'notable_books'        => 'nullable|string|max:500',
            'magazine_name'        => 'nullable|string|max:255',
            'magazine_issue_count' => 'nullable|string|max:100',
            'amount_paid'          => 'nullable|numeric|min:0',
            'payment_method'       => 'nullable|string|max:50',
            'payment_status'       => 'nullable|string|in:pending,verified,waived,refunded,free',
            'transaction_id'       => 'nullable|string|max:100',
            'status'               => 'nullable|string|in:confirmed,pending,rejected,attended,selected',
            'admin_notes'          => 'nullable|string|max:2000',
            'photo'                => 'nullable|file|mimes:jpeg,png,jpg,webp,avif|max:10240',
            'cropped_photo_data'   => 'nullable|string',
            'optimized_photo_data' => 'nullable|string',
            'form_data'            => 'nullable|array',
            'genres'               => 'nullable|array',
            'pen_name'             => 'nullable|string|max:255',
            'published_book_count' => 'nullable|integer|min:0',
        ]);

        // Clean & Format Phone using universal PhoneNormalizer
        $countryCode = $request->input('country_code', '+880');
        $pInfo = \App\Support\PhoneNormalizer::normalize($validated['phone'], $countryCode);
        $localPhone = $pInfo['local_phone'];
        $formattedPhone = $pInfo['formatted_phone'];
        $cleanDigits = $pInfo['core'];
        $queryPhones = $pInfo['query_phones'];

        // One registration per phone number per campaign, the same rule as the public form
        $duplicate = EventRegistration::where('event_campaign_id', $campaign->id)->whereIn('phone', $queryPhones)->first();
        if ($duplicate) {
            return $this->reply($request, "এই মোবাইল নম্বরে আগেই নিবন্ধন আছে (#{$duplicate->registration_number}, {$duplicate->name})।", [], false);
        }

        // Seats: the admin may go over the limit, but only knowingly
        if ($campaign->isFull() && !$request->boolean('over_limit')) {
            return $this->reply($request, 'আসন পূর্ণ (' . Bn::num($campaign->max_participants) . 'টি)। তবু যোগ করতে চাইলে "আসন পূর্ণ হলেও যোগ করুন" ঘরে টিক দিন।', ['full' => true], false);
        }

        // Auto Create or Find User
        $user = User::where(function ($q) use ($queryPhones, $pInfo) {
            $q->whereIn('phone', $queryPhones);
            if ($pInfo['is_bd'] && strlen($pInfo['core']) === 10) {
                $q->orWhere('phone', 'LIKE', '%' . $pInfo['core']);
            }
        })->first();

        if (!$user && !empty($validated['email'])) {
            $user = User::where('email', strtolower(trim($validated['email'])))->first();
        }

        if (!$user) {
            $email = !empty($validated['email']) ? strtolower(trim($validated['email'])) : 'participant_' . $cleanDigits . '@ideaabd.com';
            if (User::where('email', $email)->exists()) {
                $email = 'participant_' . $cleanDigits . '_' . time() . '@ideaabd.com';
            }
            $user = User::create([
                'name'              => $validated['name'],
                'phone'             => $localPhone,
                'email'             => $email,
                'password'          => \Illuminate\Support\Facades\Hash::make(Str::random(12)),
                'role'              => User::ROLE_CUSTOMER,
                'reg_status'        => User::STATUS_APPROVED,
                'reg_type'          => 'buyer',
                'phone_verified_at' => null,   // typed by the admin; its owner has not proved it yet
                'reg_data'          => [
                    'registered_via_admin_campaign' => $campaign->slug,
                    'registered_at'                 => now()->toDateTimeString(),
                ],
            ]);
        }

        // Form data payload
        $formData = $validated['form_data'] ?? [];
        if (!empty($validated['pen_name'])) {
            $formData['pen_name'] = $validated['pen_name'];
        }
        if (!empty($validated['genres'])) {
            $formData['genres'] = $validated['genres'];
        }
        if (isset($validated['published_book_count'])) {
            $formData['published_book_count'] = $validated['published_book_count'];
        }

        // Direct keys from registration form
        $directKeys = [
            'author_category', 'author_categories', 'art_medium', 'organization_name', 
            'published_books_count', 'notable_books', 'magazine_name', 'magazine_issue_count',
            'division', 'post_office', 'resident_type', 'country_name'
        ];
        foreach ($directKeys as $dk) {
            if ($request->filled($dk)) {
                $formData[$dk] = $request->input($dk);
            }
        }

        if ($request->filled('author_category')) {
            $catSingle = trim($request->input('author_category'));
            $formData['author_category'] = $catSingle;
            $formData['author_categories'] = [$catSingle];
        }

        if ($request->filled('division')) {
            $formData['perm_division'] = $request->input('division');
        } elseif (!empty($validated['district'])) {
            $inferredDiv = BangladeshGeo::getDivisionForDistrict($validated['district']);
            if ($inferredDiv) {
                $formData['perm_division'] = $inferredDiv;
            }
        }
        if ($request->filled('post_office')) {
            $formData['perm_post_office'] = $request->input('post_office');
        }

        // Photo Upload & Cropped / Optimized Base64 Handling
        if ($request->filled('cropped_photo_data') || $request->filled('optimized_photo_data')) {
            $rawBase64 = $request->input('cropped_photo_data') ?: $request->input('optimized_photo_data');
            if (preg_match('/^data:image\/(\w+);base64,/', $rawBase64, $type)) {
                $rawBase64 = substr($rawBase64, strpos($rawBase64, ',') + 1);
                $ext = strtolower($type[1]);
                if (!in_array($ext, ['jpeg', 'jpg', 'png', 'webp', 'gif', 'avif'], true)) {
                    $ext = 'jpg';
                }
                $fileName = \App\Services\ImageOptimizerService::convertBase64AndStore('data:image/' . $ext . ';base64,' . $rawBase64, 'campaigns/participants', 'public');
                if ($fileName) {
                    $formData['author_photo'] = $fileName;
                    $formData['student_photo'] = $fileName;
                }
            }
        } elseif ($request->hasFile('photo')) {
            $photoPath = \App\Services\ImageOptimizerService::convertAndStore($request->file('photo'), 'campaigns/participants', 'public');
            $formData['author_photo'] = $photoPath;
            $formData['student_photo'] = $photoPath;
        }

        // Generate Registration Number
        $regNumber = EventRegistration::generateRegNumber($campaign);

        $regStatus = $validated['status'] ?? 'confirmed';
        $payStatus = $validated['payment_status'] ?? ($campaign->has_fee_or_donation ? 'pending' : 'free');

        // Composite full address if needed
        $addressVal = $validated['address'] ?? null;
        if (empty($addressVal) && ($request->filled('division') || $request->filled('district') || $request->filled('thana'))) {
            $parts = array_filter([
                $request->input('post_office') ? 'পোস্ট: ' . $request->input('post_office') : null,
                $request->input('thana'),
                $request->input('district'),
                $request->input('division')
            ]);
            $addressVal = implode(', ', $parts);
        }

        $designationVal = $validated['designation_or_class'] ?? null;
        if (empty($designationVal) && $request->filled('author_category')) {
            $designationVal = $request->input('author_category');
        }

        $institutionVal = $validated['institution_or_org'] ?? null;
        if (empty($institutionVal) && $request->filled('organization_name')) {
            $institutionVal = $request->input('organization_name');
        }

        $registration = EventRegistration::create([
            'event_campaign_id'    => $campaign->id,
            'user_id'              => $user->id,
            'registration_number'  => $regNumber,
            'name'                 => $validated['name'],
            'phone'                => $localPhone,
            'email'                => $validated['email'] ?? ($user->email ?: null),
            'district'             => $validated['district'] ?? null,
            'thana'                => $validated['thana'] ?? null,
            'address'              => $addressVal,
            'institution_or_org'   => $institutionVal,
            'designation_or_class' => $designationVal,
            'amount_paid'          => floatval($validated['amount_paid'] ?? 0),
            'payment_method'       => $validated['payment_method'] ?? 'cash_or_admin',
            'payment_status'       => $payStatus,
            'transaction_id'       => $validated['transaction_id'] ?? null,
            'status'               => $regStatus,
            'admin_notes'          => $validated['admin_notes'] ?? 'অ্যাডমিন যোগ করেছেন',
            'form_data'            => $formData,
            'ip_address'           => $request->ip(),
        ]);

        return $this->reply($request, "#{$regNumber} ({$registration->name}) যোগ হয়েছে।", ['registration' => $registration]);
    }

    /**
     * Update individual participant details, status, profile, or payment.
     */
    public function updateRegistration(Request $request, EventRegistration $registration)
    {
        $validated = $request->validate([
            'name'                 => 'nullable|string|max:255',
            'phone'                => 'nullable|string|max:30',
            'email'                => 'nullable|email|max:255',
            'district'             => 'nullable|string|max:100',
            'thana'                => 'nullable|string|max:100',
            'address'              => 'nullable|string|max:500',
            'institution_or_org'   => 'nullable|string|max:255',
            'designation_or_class' => 'nullable|string|max:255',
            'amount_paid'          => 'nullable|numeric|min:0',
            'payment_method'       => 'nullable|string|max:50',
            'payment_status'       => 'nullable|string|in:pending,verified,waived,refunded,free',
            'transaction_id'       => 'nullable|string|max:100',
            'status'               => 'nullable|string|in:confirmed,pending,rejected,attended,selected',
            'admin_notes'          => 'nullable|string|max:2000',
            'photo'                => 'nullable|file|mimes:jpeg,png,jpg,webp,avif|max:10240',
            'form_data'            => 'nullable|array',
            'genres'               => 'nullable|array',
            'pen_name'             => 'nullable|string|max:255',
            'published_book_count' => 'nullable|integer|min:0',
        ]);

        $formData = $registration->form_data ?? [];
        $updateData = [];
        $oldPhoto = null;

        if (isset($validated['pen_name'])) {
            $formData['pen_name'] = $validated['pen_name'];
        }
        if (isset($validated['genres'])) {
            $formData['genres'] = $validated['genres'];
        }
        if (isset($validated['published_book_count'])) {
            $formData['published_book_count'] = $validated['published_book_count'];
        }
        if (!empty($validated['form_data']) && is_array($validated['form_data'])) {
            $formData = array_merge($formData, $validated['form_data']);
        }

        // Additional direct form inputs support (e.g. from Admin Edit Modal)
        $directKeys = [
            'resident_type', 'country_name', 'custom_country', 'state_or_city', 'zip_code', 'foreign_address',
            'perm_division', 'permanent_district', 'perm_upazila', 'perm_post_office', 'perm_village',
            'author_category', 'author_categories', 'art_medium', 'organization_name', 'published_books_count', 'notable_books', 'magazine_name', 'magazine_issue_count',
            'father_name', 'mother_name', 'guardian_name', 'guardian_phone', 'gender', 'religion', 'birth_date', 'marital_status',
            'national_id', 'father_occupation', 'mother_occupation', 'father_status', 'mother_status', 'father_income', 'mother_income', 'father_phone', 'mother_phone', 'guardian_relation', 'guardian_income',
            'family_count', 'earning_count', 'orphan_status', 'disability', 'disability_type', 'disability_details', 'current_year',
            'pay_method', 'pay_account_owner', 'pay_account_name', 'pay_account_no', 'pay_bank_name', 'pay_bank_branch',
            'prev_joyee', 'books_read_count', 'reading_habit', 'books_read_names', 'scholarship_reason',
            'library_name', 'library_type', 'established_year', 'reg_no', 'president_name', 'president_phone', 'secretary_name', 'secretary_phone',
            'reader_count', 'current_book_count', 'preferred_genres'
        ];
        foreach ($directKeys as $dk) {
            if ($request->has($dk)) {
                $formData[$dk] = $request->input($dk);
            }
        }

        if ($request->filled('perm_division')) {
            $formData['perm_division'] = $request->input('perm_division');
        } elseif ($request->filled('division')) {
            $formData['perm_division'] = $request->input('division');
        } elseif (!empty($validated['district']) && empty($formData['perm_division'])) {
            $inferredDiv = BangladeshGeo::getDivisionForDistrict($validated['district']);
            if ($inferredDiv) {
                $formData['perm_division'] = $inferredDiv;
            }
        }

        if ($request->has('author_category') && is_string($request->input('author_category'))) {
            $catSingle = trim($request->input('author_category'));
            if ($catSingle !== '') {
                $formData['author_category'] = $catSingle;
                $formData['author_categories'] = [$catSingle];

                // If moving away from editor to writer (লেখক, কবি ইত্যাদি)
                $isEditor = (mb_strpos($catSingle, 'সম্পাদক') !== false || mb_strpos($catSingle, 'লিটিলম্যাগ') !== false);
                if (!$isEditor) {
                    if ($request->boolean('clear_magazine') || !$request->filled('magazine_name')) {
                        $formData = $this->putMagazineAside($formData, $registration->form_data ?? []);
                    }
                    if ($registration->designation_or_class === 'সম্পাদক' || mb_strpos((string)$registration->designation_or_class, 'সম্পাদক') !== false) {
                        $updateData['designation_or_class'] = $catSingle;
                    }
                } else {
                    $formData = $this->bringMagazineBack($formData);
                }
            }
        } elseif ($request->has('author_categories') && is_array($request->input('author_categories'))) {
            $catList = array_values(array_filter($request->input('author_categories')));
            $formData['author_categories'] = $catList;
            $formData['author_category'] = implode(', ', $catList);
        }

        // Resident Type & Country Normalization
        $resType = $request->input('resident_type', $formData['resident_type'] ?? 'domestic');
        if ($resType === 'international' || $resType === 'foreign') {
            $formData['resident_type'] = 'international';
            $cName = $request->input('country_name', $formData['country_name'] ?? '');
            if ($cName === 'OTHER' && $request->filled('custom_country')) {
                $cName = trim($request->input('custom_country'));
            }
            $formData['country_name'] = $cName ?: 'Foreign/International';
        } else {
            $formData['resident_type'] = 'domestic';
            $formData['country_name'] = 'বাংলাদেশ (Bangladesh)';
            unset($formData['custom_country'], $formData['state_or_city'], $formData['zip_code'], $formData['foreign_address']);
        }

        // Photo Replacement / Cropper Handling
        if ($request->filled('cropped_photo_data')) {
            $base64 = $request->input('cropped_photo_data');
            if (preg_match('/^data:image\/(\w+);base64,/', $base64)) {
                $filename = \App\Services\ImageOptimizerService::convertBase64AndStore($base64, 'campaigns/participants', 'public');
                if (!$filename) {
                    return $this->reply($request, 'ছবিটি পড়া যায়নি। অন্য একটি ছবি দিন।', [], false);
                }
                $oldPhoto = $formData['student_photo'] ?? ($formData['author_photo'] ?? null);
                $formData['author_photo'] = $filename;
                $formData['student_photo'] = $filename;
            }
        } elseif ($request->hasFile('photo')) {
            $oldPhoto = $formData['student_photo'] ?? ($formData['author_photo'] ?? null);
            $newPhoto = \App\Services\ImageOptimizerService::convertAndStore($request->file('photo'), 'campaigns/participants', 'public');
            $formData['author_photo'] = $newPhoto;
            $formData['student_photo'] = $newPhoto;
        }

        $updateData = array_merge($updateData, array_filter($validated, fn($k) => in_array($k, [
            'name', 'phone', 'email', 'district', 'thana', 'address',
            'institution_or_org', 'designation_or_class', 'amount_paid',
            'payment_method', 'payment_status', 'transaction_id', 'status', 'admin_notes'
        ]), ARRAY_FILTER_USE_KEY));

        if (!empty($updateData['phone'])) {
            $updateData['phone'] = \App\Support\PhoneNormalizer::toLocal($updateData['phone']);
        }

        $oldStatus = $registration->status;
        $updateData['form_data'] = $formData;

        $registration->update($updateData);

        if (is_string($oldPhoto) && $oldPhoto !== '' && Storage::disk('public')->exists($oldPhoto)) {
            Storage::disk('public')->delete($oldPhoto);   // the new picture is safely saved by now
        }

        $note = '';
        if ($request->boolean('sync_user_phone') && $registration->user && !empty($updateData['phone'])) {
            $note = $this->setAccountPhone($registration->user, $updateData['phone'], $request->user());
            $note = $note ? ' তবে অ্যাকাউন্টের নম্বর বদলানো হয়নি: ' . $note : ' অ্যাকাউন্টের নম্বরও বদলেছে।';
        }

        $sms = $this->tellAboutStatus($registration, $oldStatus, $request->boolean('send_sms', true));

        return $this->reply($request, "#{$registration->registration_number} সংরক্ষণ হয়েছে।" . ($sms ? ' এসএমএস পাঠানো হচ্ছে।' : '') . $note, ['registration' => $registration]);
    }

    /** The magazine's name is kept aside when its editor becomes a writer, so a wrong click can be undone. */
    private function putMagazineAside(array $new, array $old): array
    {
        $kept = array_filter(['magazine_name' => $old['magazine_name'] ?? null, 'magazine_issue_count' => $old['magazine_issue_count'] ?? null], fn ($v) => trim((string) $v) !== '');
        if ($kept) {
            $new['previous_magazine'] = $kept;
        }
        unset($new['magazine_name'], $new['magazine_issue_count']);

        return $new;
    }

    private function bringMagazineBack(array $formData): array
    {
        if (trim((string) ($formData['magazine_name'] ?? '')) === '' && !empty($formData['previous_magazine']) && is_array($formData['previous_magazine'])) {
            $formData = array_merge($formData, \Illuminate\Support\Arr::only($formData['previous_magazine'], ['magazine_name', 'magazine_issue_count']));
            unset($formData['previous_magazine']);
        }

        return $formData;
    }

    /**
     * Gives an account another phone number, or says why not. The number is a login and a password-reset address:
     * it must not belong to someone else, only the administrator touches a staff account, and its owner proves it again.
     */
    private function setAccountPhone(User $user, string $phone, ?User $by): ?string
    {
        $info = \App\Support\PhoneNormalizer::normalize($phone);
        if (empty($info['core']) || strlen($info['core']) < 7) {
            return 'নম্বরটি ঠিক নয়।';
        }
        if (!$by?->isAdmin() && (!in_array($user->role, [User::ROLE_CUSTOMER, null, ''], true) || $user->custom_role_id)) {
            return 'এই অ্যাকাউন্টের নম্বর শুধু প্রধান অ্যাডমিন বদলাতে পারেন।';
        }
        $other = User::where('id', '!=', $user->id)->whereIn('phone', $info['query_phones'])->first();
        if ($other) {
            return "এই নম্বরে আরেকটি অ্যাকাউন্ট আছে (#{$other->id}, {$other->name})।";
        }
        if (in_array($user->phone, $info['query_phones'], true)) {
            return null;
        }
        $data = is_array($user->reg_data) ? $user->reg_data : [];
        unset($data['phone_verified_at']);
        $user->forceFill(['phone' => $info['local_phone'], 'phone_verified_at' => null, 'reg_data' => $data])->save();

        return null;
    }

    /** SMS only when the answer is new: yes to someone not yet approved, or no to someone not yet refused. */
    private function tellAboutStatus(EventRegistration $r, ?string $oldStatus, bool $send = true): bool
    {
        $wasYes = in_array($oldStatus, CampaignFilter::APPROVED, true);
        $text = match (true) {
            $r->status === 'selected' && $oldStatus !== 'selected' && $r->isScholarship() => CampaignSms::selected($r),
            in_array($r->status, ['confirmed', 'approved', 'selected'], true) && !$wasYes => CampaignSms::approval($r),
            $r->status === 'rejected' && $oldStatus !== 'rejected' => CampaignSms::rejection($r),
            default => null,
        };
        if (!$send || $text === null || !$r->phone) {
            return false;
        }
        try {
            $this->smsLater($r->phone, $text, $r);

            return true;
        } catch (\Throwable $e) {
            Log::warning('Campaign status SMS error: ' . $e->getMessage());

            return false;
        }
    }
    /**
     * Delete individual participant registration.
     */
    public function destroyRegistration(Request $request, EventRegistration $registration)
    {
        $regNumber = $registration->registration_number;
        $name = $registration->name;

        // the photo stays: a deleted registration can still be brought back whole
        $registration->delete();

        return $this->reply($request, "#{$regNumber} ({$name}) মুছে ফেলা হয়েছে।");
    }

    /**
     * Synchronize or resolve phone conflict between registration and linked user account.
     */
    public function syncUserPhone(Request $request, EventRegistration $registration)
    {
        $user = $registration->user;

        if (!$user && !empty($registration->phone)) {
            $found = User::whereIn('phone', \App\Support\PhoneNormalizer::normalize($registration->phone)['query_phones'])->first();
            if ($found) {
                $registration->update(['user_id' => $found->id]);

                return $this->safeJsonSuccess("নিবন্ধনটি {$found->name}-এর অ্যাকাউন্টের (#{$found->id}) সঙ্গে যুক্ত হয়েছে।");
            }
        }
        if (!$user) {
            return $this->safeJsonError('কোনো অ্যাকাউন্ট পাওয়া যায়নি।', 404);
        }

        if ($request->input('direction', 'to_reg') === 'to_user') {
            if ($why = $this->setAccountPhone($user, (string) $registration->phone, $request->user())) {
                return $this->safeJsonError($why);
            }

            return $this->safeJsonSuccess("{$user->name}-এর অ্যাকাউন্টের নম্বর এখন {$user->phone}। প্রথমবার ব্যবহারে নম্বরটি যাচাই করতে হবে।");
        }

        if (!$user->phone) {
            return $this->safeJsonError('অ্যাকাউন্টে কোনো নম্বর নেই।');
        }
        $taken = EventRegistration::where('event_campaign_id', $registration->event_campaign_id)->where('id', '!=', $registration->id)
            ->whereIn('phone', \App\Support\PhoneNormalizer::normalize($user->phone)['query_phones'])->first();
        if ($taken) {
            return $this->safeJsonError("এই নম্বরে আরেকটি নিবন্ধন আছে (#{$taken->registration_number}, {$taken->name})।");
        }
        $registration->update(['phone' => $user->phone]);

        return $this->safeJsonSuccess("নিবন্ধনের নম্বর এখন অ্যাকাউন্টের মতো: {$user->phone}");
    }
    /**
     * Resolve Division/District Geo conflict by syncing the canonical division for the participant's district.
     */
    public function resolveGeoConflict(Request $request, EventRegistration $registration)
    {
        $rawDist = trim($registration->district ?? $registration->form_data['district'] ?? $registration->form_data['perm_district'] ?? '');
        $normDist = \App\Support\BangladeshGeo::normalizeDistrict($rawDist);
        $expectedDiv = $normDist ? \App\Support\BangladeshGeo::getDivisionForDistrict($normDist) : null;

        if (empty($expectedDiv)) {
            $expectedDiv = BangladeshGeo::normalizeDivision((string) $request->input('target_division'));
            $expectedDiv = isset(BangladeshGeo::DIVISIONS[$expectedDiv]) ? $expectedDiv : null;
        }

        if (empty($expectedDiv)) {
            return response()->json([
                'success' => false,
                'message' => "'{$rawDist}' কোন বিভাগে, তা বের করা যায়নি। জেলার বানান ঠিক করুন।",
            ], 422);
        }

        $formData = (array) ($registration->form_data ?? []);
        $formData['perm_division'] = $expectedDiv;
        if (isset($formData['division'])) {
            $formData['division'] = $expectedDiv;
        }

        $updateData = ['form_data' => $formData];

        $registration->update($updateData);

        $msg = "নিবন্ধন #{$registration->registration_number} ({$registration->name})-এর বিভাগ সংশোধন করে '{$expectedDiv}' করা হয়েছে।";

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success'           => true,
                'message'           => $msg,
                'resolved_division' => $expectedDiv,
                'resolved_district' => $normDist ?: $rawDist,
                'registration_id'   => $registration->id,
            ]);
        }

        return back()->with('success', $msg);
    }

    /**
     * Bulk resolve all Division/District geo conflicts for an entire event campaign.
     */
    public function bulkResolveGeoConflicts(Request $request, EventCampaign $campaign)
    {
        $registrations = $campaign->registrations;
        $resolvedCount = 0;

        foreach ($registrations as $reg) {
            $rawDiv = trim($reg->form_data['perm_division'] ?? $reg->form_data['division'] ?? '');
            $rawDist = trim($reg->district ?? $reg->form_data['district'] ?? $reg->form_data['perm_district'] ?? '');

            $normDiv = \App\Support\BangladeshGeo::normalizeDivision($rawDiv);
            $normDist = \App\Support\BangladeshGeo::normalizeDistrict($rawDist);
            $expectedDiv = $normDist ? \App\Support\BangladeshGeo::getDivisionForDistrict($normDist) : null;

            if (!empty($normDiv) && !empty($expectedDiv) && $normDiv !== $expectedDiv) {
                $formData = (array) ($reg->form_data ?? []);
                $formData['perm_division'] = $expectedDiv;
                if (isset($formData['division'])) {
                    $formData['division'] = $expectedDiv;
                }
                $updateData = ['form_data' => $formData];
                $reg->update($updateData);
                $resolvedCount++;
            }
        }

        $msg = Bn::num($resolvedCount) . 'টি নিবন্ধনের বিভাগ ঠিক করা হয়েছে।';

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success'        => true,
                'message'        => $msg,
                'resolved_count' => $resolvedCount,
            ]);
        }

        return back()->with('success', $msg);
    }

    /**
     * One-click Toggle Selection / Award of Scholarship (বৃত্তিপ্রাপ্ত নির্বাচিত বাটন).
     */
    public function toggleScholarship(Request $request, EventRegistration $registration)
    {
        $isAwarded = ($registration->status === 'selected' || !empty($registration->form_data['is_scholarship_awarded']));
        $newAwarded = !$isAwarded;
        
        $formData = $registration->form_data ?? [];
        $formData['is_scholarship_awarded'] = $newAwarded;
        $formData['scholarship_awarded_at'] = $newAwarded ? now()->toDateTimeString() : null;

        $registration->update([
            'status'    => $newAwarded ? 'selected' : 'confirmed',
            'form_data' => $formData,
        ]);

        $msg = $newAwarded 
            ? "#{$registration->registration_number} ({$registration->name}) বৃত্তির জন্য নির্বাচিত হয়েছেন।"
            : "#{$registration->registration_number} ({$registration->name}) নির্বাচিত তালিকা থেকে বাদ গেছেন।";

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success'    => true,
                'is_awarded' => $newAwarded,
                'status'     => $registration->status,
                'message'    => $msg,
            ]);
        }

        return back()->with('success', $msg);
    }

    /** SMS gateways can take many seconds per message; send after the admin already has the page back. */
    protected function smsLater(string $phone, string $text, ?EventRegistration $registration = null): void
    {
        $cleanPhone = \App\Support\PhoneNormalizer::toE164($phone) ?: $phone;
        $campaignTitle = $registration?->campaign?->title ?? 'Event';
        \App\Services\SmsService::sendAsync($cleanPhone, $text, [
            'source'   => 'admin',
            'purpose'  => 'campaign',
            'campaign' => 'Event Action: ' . $campaignTitle,
        ]);
    }

    private function statusFrom(string $word): ?string
    {
        return match (strtolower(trim($word))) {
            'rejected', 'reject', 'cancel', 'cancelled' => 'rejected',
            'pending', 'unapprove', 'unapproved', 'reset', 'mark_pending' => 'pending',
            'confirmed', 'confirm', 'approved', 'approve' => 'confirmed',
            'selected', 'select' => 'selected',
            'attended', 'attend', 'mark_attended' => 'attended',
            default => null,
        };
    }

    /**
     * One-click Status Update (Approve, Reject, Pending) for Event/Writer Delegate Registrations.
     */
    public function toggleApproval(Request $request, EventRegistration $registration)
    {
        $new = $this->statusFrom((string) ($request->input('status') ?: $request->input('action')))
            ?? ($registration->isApproved() ? 'pending' : 'confirmed');
        $old = $registration->status;
        // "approve" for someone who already came (or is already approved) changes nothing and sends nothing
        $same = $old === $new || ($new === 'confirmed' && $registration->isApproved());
        if (!$same) {
            $registration->update(['status' => $new]);
        }
        $sms = !$same && $this->tellAboutStatus($registration, $old, $request->boolean('send_sms', true));

        $who = "#{$registration->registration_number} ({$registration->name})";
        $msg = $same
            ? "{$who} আগে থেকেই {$registration->statusLabel()}। কিছু বদলায়নি, এসএমএসও যায়নি।"
            : "{$who} এখন {$registration->statusLabel()}।" . ($sms ? ' এসএমএস পাঠানো হচ্ছে।' : '');

        $counts = $registration->campaign ? CampaignAnalysis::counts($registration->campaign) : ['pending' => 0, 'confirmed' => 0];

        return $this->reply($request, $msg, [
            'status'          => $registration->status,
            'status_label'    => $registration->statusLabel(),
            'approved'        => $registration->isApproved(),
            'sms'             => $sms,
            'registration_id' => $registration->id,
            'pending_count'   => $counts['pending'],
            'confirmed_count' => $counts['confirmed'],
        ]);
    }

    /**
     * Handle bulk actions on selected registrations.
     */
    public function bulkAction(Request $request, EventCampaign $campaign)
    {
        $action = (string) $request->input('action');
        $raw = $request->input('selected_ids');
        $ids = array_values(array_unique(array_filter(array_map('intval', is_array($raw) ? $raw : (json_decode((string) $raw, true) ?: [])))));
        if (!$ids) {
            return $this->reply($request, 'আগে তালিকা থেকে অন্তত একজনকে বেছে নিন।', [], false);
        }

        $regs = $campaign->registrations()->whereIn('id', $ids)->get()->each->setRelation('campaign', $campaign);
        $total = $regs->count();
        $send = $request->boolean('send_sms', true);
        $changed = $sent = 0;
        $status = $action === 'select_scholarship' ? 'selected' : ($action === 'delete' ? null : $this->statusFrom($action));

        if ($status) {
            foreach ($regs as $r) {
                if ($r->status === $status || ($status === 'confirmed' && $r->isApproved())) {
                    continue;
                }
                $old = $r->status;
                $data = ['status' => $status];
                if ($action === 'select_scholarship') {
                    $data['form_data'] = ['is_scholarship_awarded' => true, 'scholarship_awarded_at' => now()->toDateTimeString()] + ($r->form_data ?? []);
                }
                $r->update($data);
                $changed++;
                $sent += $this->tellAboutStatus($r, $old, $send) ? 1 : 0;
            }
            $msg = Bn::num($changed) . ' জন এখন ' . EventRegistration::STATUS_LABELS[$status] . '।'
                . ($changed < $total ? ' ' . Bn::num($total - $changed) . ' জন আগে থেকেই তাই ছিলেন।' : '')
                . ($sent ? ' ' . Bn::num($sent) . ' জনকে এসএমএস পাঠানো হচ্ছে।' : '');
        } elseif ($action === 'verify_payment') {
            foreach ($regs->where('payment_status', 'pending') as $r) {
                $r->update(['payment_status' => 'verified']);
                $changed++;
            }
            $msg = Bn::num($changed) . ' জনের পেমেন্ট যাচাই করা হয়েছে।' . ($changed < $total ? ' বাকিদের যাচাই করার কিছু ছিল না।' : '');
        } elseif ($action === 'resolve_geo') {
            foreach ($regs as $r) {
                $dist = BangladeshGeo::normalizeDistrict(trim((string) ($r->district ?? $r->form_data['district'] ?? $r->form_data['perm_district'] ?? '')));
                $div = $dist ? BangladeshGeo::getDivisionForDistrict($dist) : null;
                $fd = (array) ($r->form_data ?? []);
                if (!$div || ($fd['perm_division'] ?? null) === $div) {
                    continue;
                }
                $fd['perm_division'] = $div;
                if (isset($fd['division'])) {
                    $fd['division'] = $div;
                }
                $r->update(['form_data' => $fd]);
                $changed++;
            }
            $msg = Bn::num($changed) . 'টি নিবন্ধনের বিভাগ ঠিক করা হয়েছে।';
        } elseif ($action === 'delete') {
            $regs->each->delete();
            $changed = $total;
            $msg = Bn::num($total) . 'টি নিবন্ধন মুছে ফেলা হয়েছে।';
        } else {
            return $this->reply($request, 'এই কাজটি চেনা যায়নি।', [], false, 400);
        }

        $counts = CampaignAnalysis::counts($campaign);

        return $this->reply($request, $msg, [
            'count'           => $changed,
            'sms_count'       => $sent,
            'action'          => $action,
            'selected_ids'    => $ids,
            'pending_count'   => $counts['pending'],
            'confirmed_count' => $counts['confirmed'],
        ]);
    }
    /**
     * Update Custom Delegate Card Background Design & Theme.
     */
    public function updateCardDesign(Request $request, EventCampaign $campaign)
    {
        try {
            $fSettings = $campaign->form_settings ?? [];
            $cardDesign = is_array($fSettings['card_design'] ?? null) ? $fSettings['card_design'] : [];
            $drop = [];   // replaced pictures, removed only after the design is saved

            // what goes into the card's style is a number in range, a colour, or a word from a list
            $int = fn (string $key, int $default, int $min, int $max) => max($min, min($max, (int) $request->input($key, $cardDesign[$key] ?? $default)));
            $color = function (string $input, string $key, string $default) use ($request, $cardDesign) {
                $saved = EventCampaign::hexColor($cardDesign[$key] ?? null, $default);

                return EventCampaign::hexColor($request->input($input), $saved);
            };
            $text = fn (string $key, string $default, int $max = 300) => Str::limit(trim(strip_tags((string) $request->input($key, $cardDesign[$key] ?? $default))), $max, '');
            $pick = fn (string $key, string $default, array $list) => in_array($request->input($key, $cardDesign[$key] ?? $default), $list, true) ? $request->input($key, $cardDesign[$key] ?? $default) : $default;

            // 1. Background Image Handling
            if ($request->boolean('remove_bg_image')) {
                $drop[] = $cardDesign['bg_image'] ?? null;
                $cardDesign['bg_image'] = null;
            } elseif ($request->hasFile('card_bg_image')) {
                $request->validate(['card_bg_image' => 'nullable|file|mimes:jpeg,png,jpg,webp,svg,gif,bmp|max:12288'], self::MESSAGES);
                $path = CampaignFiles::store($request->file('card_bg_image'), 'campaigns/cards');
                $drop[] = $cardDesign['bg_image'] ?? null;
                $cardDesign['bg_image'] = $path;
            }

            // 1.1 The card has one logo, the event's own. Settings of the first one, which no card draws, go away.
            $drop[] = $cardDesign['logo_image'] ?? null;
            unset($cardDesign['logo_image'], $cardDesign['logo_size'], $cardDesign['logo_offset_x'], $cardDesign['logo_offset_y'], $cardDesign['show_logo_border'], $cardDesign['logo_border_width']);

            // 1.2 Event Logo Image Handling (হেডারের দ্বিতীয় ইভেন্ট লোগো)
            if ($request->boolean('remove_event_logo_image')) {
                $drop[] = $cardDesign['event_logo_image'] ?? null;
                $cardDesign['event_logo_image'] = null;
            } elseif ($request->hasFile('card_event_logo_image')) {
                $request->validate(['card_event_logo_image' => 'nullable|file|mimes:jpeg,png,jpg,webp,svg,gif,bmp|max:8192'], self::MESSAGES);
                $eventLogoPath = CampaignFiles::store($request->file('card_event_logo_image'), 'campaigns/logos');
                $drop[] = $cardDesign['event_logo_image'] ?? null;
                $cardDesign['event_logo_image'] = $eventLogoPath;
            }

            // the designer's switch (a hidden 0 + a checkbox 1); remembered as a real choice from now on
            $set = [
                'show_event_logo' => $request->boolean('show_event_logo'),
                'event_logo_set'  => true,
                'event_logo_size' => $int('event_logo_size', 64, 20, 200),
                'event_logo_offset_x' => $int('event_logo_offset_x', 0, -300, 300),
                'event_logo_offset_y' => $int('event_logo_offset_y', 0, -300, 300),

                'card_theme'  => preg_replace('/[^a-z0-9_-]/i', '', $text('card_theme', 'ochre_gold', 30)) ?: 'ochre_gold',
                'font_family' => $pick('font_family', 'Hind Siliguri', array_merge(EventCampaign::FORM_FONTS, ['SolaimanLipi'])),
                'bg_overlay_opacity' => $int('bg_overlay_opacity', 0, 0, 100),
                'bg_blur'     => $int('bg_blur', 0, 0, 20),

                'show_header'      => $request->has('show_header'),
                'show_logo'        => false,
                'anniversary_text' => $text('anniversary_text', ''),
                'title_text'       => $text('title_text', ''),
                'subtitle_text'    => $text('subtitle_text', ''),
                'show_badge'       => false,
                'badge_text'       => Str::limit(trim(strip_tags((string) $request->input('card_badge_text', ''))), 60, ''),

                'show_photo'          => $request->has('show_photo'),
                'photo_size'          => $int('photo_size', 82, 30, 200),
                'photo_offset_x'      => $int('photo_offset_x', 0, -300, 300),
                'photo_offset_y'      => $int('photo_offset_y', 0, -300, 300),
                'photo_scale'         => $int('photo_scale', 100, 40, 300),
                'photo_border_radius' => $pick('photo_border_radius', '50%', ['50%', '20px', '10px', '0px']),
                'photo_border_width'  => $int('photo_border_width', 3, 0, 20),
                'photo_shadow'        => $pick('photo_shadow', 'soft', ['soft', 'deep', 'glow', 'none']),
                'photo_brightness'    => $int('photo_brightness', 100, 20, 200),
                'photo_contrast'      => $int('photo_contrast', 100, 20, 200),
                'photo_grayscale'     => $int('photo_grayscale', 0, 0, 100),
                'photo_sepia'         => $int('photo_sepia', 0, 0, 100),
                'photo_name_gap'      => $int('photo_name_gap', 10, 0, 100),

                // the name stands on the picture without a plate behind it
                'show_name_plate' => false, 'show_plate_bg' => false, 'plate_padding' => 0, 'plate_bg_opacity' => 0,
                'plate_border_width' => 0, 'plate_border_color' => 'transparent', 'plate_border_radius' => 0,
                'text_shadow'           => $pick('text_shadow', 'white', ['white', 'none']),
                'name_font_size'        => $int('name_font_size', 16, 8, 48),
                'name_offset_x'         => $int('name_offset_x', 0, -300, 300),
                'name_offset_y'         => $int('name_offset_y', 0, -300, 300),
                'designation_font_size' => $int('designation_font_size', 10, 6, 36),
                'location_font_size'    => $int('location_font_size', 9, 6, 36),
                'name_line_height'      => max(0.8, min(3, (float) $request->input('name_line_height', $cardDesign['name_line_height'] ?? 1.25))),
                'name_spacing'          => $int('name_spacing', 2, 0, 40),

                'show_quote'      => $request->has('show_quote'),
                'quote_text'      => $text('quote_text', '', 500),
                'quote_font_size' => $int('quote_font_size', 11, 6, 40),
                'quote_offset_x'  => $int('quote_offset_x', 0, -300, 300),
                'quote_offset_y'  => $int('quote_offset_y', 0, -300, 300),
                'show_artwork'    => false,

                'show_qr_code'    => $request->has('show_qr_code') || $request->has('show_organizers'),
                'qr_code_size'    => $int('qr_code_size', 78, 40, 200),
                'qr_offset_x'     => $int('qr_offset_x', 0, -300, 300),
                'qr_offset_y'     => $int('qr_offset_y', 0, -300, 300),
                'qr_caption_text' => $text('qr_caption_text', 'উপস্থিতি যাচাই ও নিশ্চিতকরণ QR কোড', 150),
                'qr_subtext'      => $text('qr_subtext', 'ক্লিক বা স্ক্যান করলেই অনুষ্ঠানে উপস্থিতি নিশ্চিত হবে', 150),
            ];
            $set['show_organizers'] = $set['show_qr_code'];
            foreach ([['card_bg_color', 'bg_color', '#c98c21'], ['card_theme_color', 'theme_color', '#7f1d1d'], ['card_text_color', 'text_color', '#ffffff'],
                ['plate_bg_color', 'plate_bg_color', '#ecd8b4'], ['anniv_color', 'anniv_color', '#ffffff'], ['title_color', 'title_color', '#ffffff'],
                ['subtitle_color', 'subtitle_color', '#ffffff'], ['name_color', 'name_color', '#0f172a'], ['meta_color', 'meta_color', '#334155'],
                ['quote_color', 'quote_color', '#ffffff'], ['org_color', 'org_color', '#ffffff'], ['bg_overlay_color', 'bg_overlay_color', '#000000'],
                ['photo_border_color', 'photo_border_color', '#ffffff'], ['designation_color', 'designation_color', '#334155'], ['location_color', 'location_color', '#475569']] as [$input, $key, $default]) {
                $set[$key] = $color($input, $key, $default);
            }
            foreach ([1, 2, 3] as $n) {   // organisers: only what this campaign's admin wrote
                foreach (['name' => 100, 'role' => 200, 'phone' => 30] as $part => $max) {
                    if ($request->has("org_{$n}_{$part}")) {
                        $set["org_{$n}_{$part}"] = $text("org_{$n}_{$part}", '', $max);
                    }
                }
            }
            $cardDesign = array_merge($cardDesign, $set);

            // Stickers, stamps and other pictures placed on the card
            if ($request->has('custom_objects_json')) {
                $decoded = json_decode((string) $request->input('custom_objects_json'), true);
                if (is_array($decoded)) {
                    $cardDesign['custom_objects'] = $this->cleanObjects($decoded);
                }
            }

            $fSettings['card_design'] = $cardDesign;
            $campaign->update(['form_settings' => $fSettings]);
            array_map([CampaignFiles::class, 'drop'], $drop);

            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success'        => true,
                    'card_design'    => $cardDesign,
                    'bg_image_url'   => !empty($cardDesign['bg_image']) ? asset('storage/' . $cardDesign['bg_image']) : null,
                    'event_logo_image_url' => !empty($cardDesign['event_logo_image']) ? asset('storage/' . $cardDesign['event_logo_image']) : null,
                    'message'              => 'কার্ডের ডিজাইন সংরক্ষণ হয়েছে।',
                ]);
            }

            return back()->with('success', 'কার্ডের ডিজাইন সংরক্ষণ হয়েছে।');
        } catch (\Illuminate\Validation\ValidationException $ve) {
            $msg = implode(' ', \Illuminate\Support\Arr::flatten($ve->errors()));
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }
            return back()->withErrors($ve->errors())->withInput();
        } catch (\Throwable $e) {
            \Log::error('Card Customizer Error: ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => 'সংরক্ষণ ব্যর্থ: ' . \App\Support\SafeError::text($e)], 500);
            }
            return back()->with('error', 'সংরক্ষণ ব্যর্থ হয়েছে: ' . \App\Support\SafeError::text($e));
        }
    }

    /** Objects on the card: known keys only, numbers in range, and a picture from our own storage or drawn in the page. */
    private function cleanObjects(array $objects): array
    {
        $out = [];
        foreach (array_slice(array_values($objects), 0, 40) as $o) {
            $url = is_array($o) ? trim((string) ($o['url'] ?? '')) : '';
            $rel = CampaignFiles::relative($url);
            if (str_starts_with($url, 'data:image/')) {
                $ok = strlen($url) < 700000 && preg_match('#^data:image/(png|jpe?g|webp|gif|svg\+xml)[;,][^"\'<>\s]*$#i', $url);
            } else {
                $ok = $rel !== null && str_starts_with($rel, 'campaigns/') && Storage::disk('public')->exists($rel);
                $url = $ok ? asset('storage/' . $rel) : '';
            }
            if (!$ok) {
                continue;
            }
            $n = fn (string $k, float $default, float $min, float $max) => max($min, min($max, is_numeric($o[$k] ?? null) ? (float) $o[$k] : $default));
            $out[] = [
                'id'       => preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($o['id'] ?? '')) ?: 'obj_' . Str::random(8),
                'name'     => Str::limit(strip_tags((string) ($o['name'] ?? '')), 60, ''),
                'type'     => preg_replace('/[^a-z_-]/i', '', (string) ($o['type'] ?? 'image')) ?: 'image',
                'url'      => $url,
                'x'        => $n('x', 50, -500, 1000),
                'y'        => $n('y', 50, -500, 1000),
                'width'    => $n('width', 60, 5, 600),
                'opacity'  => $n('opacity', 100, 0, 100),
                'rotation' => $n('rotation', 0, -360, 360),
                'zIndex'   => (int) $n('zIndex', 10, 0, 200),
            ];
        }

        return $out;
    }

    /**
     * Upload an object/sticker/badge asset for the card customizer studio.
     */
    public function uploadCardObject(Request $request, EventCampaign $campaign)
    {
        try {
            $request->validate([
                'object_file' => 'required|file|mimes:jpeg,png,jpg,webp,svg,gif,bmp|max:12288',
            ], self::MESSAGES);

            $path = CampaignFiles::store($request->file('object_file'), 'campaigns/objects');
            $url = asset('storage/' . $path);

            return response()->json([
                'success' => true,
                'path'    => $path,
                'url'     => $url,
                'name'    => $request->file('object_file')->getClientOriginalName(),
                'message' => 'অবজেক্ট সফলভাবে আপলোড হয়েছে।',
            ]);
        } catch (\Illuminate\Validation\ValidationException $ve) {
            return response()->json([
                'success' => false,
                'message' => implode(' ', \Illuminate\Support\Arr::flatten($ve->errors())),
            ], 422);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'অবজেক্ট আপলোড ব্যর্থ: ' . \App\Support\SafeError::text($e),
            ], 500);
        }
    }

    /**
     * Update 50-mark Viva Assessment Evaluation for scholarship applicant.
     */
    public function updateVivaEvaluation(Request $request, EventRegistration $registration)
    {
        // the sheet's own maximum for each head: 50 in all
        $limits = ['viva_attendance' => 1, 'viva_documents' => 2, 'viva_attire' => 10, 'viva_future_plan' => 10, 'viva_reading_habit' => 10, 'viva_volunteer_exp' => 10, 'viva_iq' => 7];
        $marks = [];
        $names = ['viva_attendance' => 'উপস্থিতি', 'viva_documents' => 'কাগজপত্র', 'viva_attire' => 'পোশাক ও আচরণ', 'viva_future_plan' => 'ভবিষ্যৎ পরিকল্পনা', 'viva_reading_habit' => 'পাঠাভ্যাস', 'viva_volunteer_exp' => 'স্বেচ্ছাসেবা', 'viva_iq' => 'সাধারণ জ্ঞান'];
        foreach ($limits as $key => $max) {
            $typed = trim(Bn::latin($request->input($key, 0)));
            $value = $typed === '' ? 0.0 : $typed;
            if (!is_numeric($value) || $value < 0 || $value > $max) {
                return $this->reply($request, "{$names[$key]}: নম্বর ০ থেকে " . Bn::num($max) . '-এর মধ্যে হবে।', ['field' => $key], false);
            }
            $marks[$key] = (float) $value;
        }
        $totalScore = array_sum($marks);
        $formData = array_merge($registration->form_data ?? [], $marks, ['viva_total' => $totalScore]);

        $isAwarded = $request->boolean('is_awarded', false);
        if ($isAwarded) {
            $formData['is_scholarship_awarded'] = true;
            $formData['scholarship_awarded_at'] = now()->toDateTimeString();
        }

        $registration->update([
            'status'    => $isAwarded ? 'selected' : ($registration->status === 'selected' ? 'selected' : 'attended'),
            'form_data' => $formData,
        ]);

        $msg = "#{$registration->registration_number}-এর নম্বর সংরক্ষণ হয়েছে: " . Bn::num($totalScore, fmod($totalScore, 1) ? 1 : 0) . '/৫০';

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success'     => true,
                'total_score' => $totalScore,
                'is_awarded'  => $isAwarded,
                'status'      => $registration->status,
                'message'     => $msg,
            ]);
        }

        return back()->with('success', $msg);
    }

    /**
     * Print applicant scholarship/event form or pass.
     */
    public function printRegistration(EventRegistration $registration)
    {
        $registration->load('campaign', 'user');

        $isScholarship = $registration->campaign->isScholarship();
        if ($isScholarship) {
            $viewName = 'frontend.events.scholarship_form_print';
        } elseif ($registration->isLibrary()) {
            $viewName = 'frontend.events.library_form_print';
        } else {
            $viewName = 'frontend.events.ticket_print';
        }

        return view($viewName, [
            'registration' => $registration,
            'campaign'     => $registration->campaign,
            'isPdf'        => false,
        ]);
    }

    /**
     * Download applicant scholarship/event form or pass as PDF.
     */
    public function pdfRegistration(EventRegistration $registration)
    {
        $registration->load('campaign', 'user');

        $isScholarship = $registration->campaign->isScholarship();
        
        if (!$isScholarship) {
            return redirect()->route('event.registration.print', [
                'registrationNumber' => $registration->registration_number,
                'download'           => 1,
            ]);
        }

        $viewName = 'frontend.events.scholarship_form_print';
        $pdf = Pdf::loadView($viewName, [
            'registration' => $registration,
            'isPdf'        => true,
        ]);

        $pdf->setPaper('letter', 'portrait');
        $pdf->setOptions([
            'isHtml5ParserEnabled' => true,
            'isRemoteEnabled'      => true,
            'defaultFont'          => 'sans-serif',
        ]);

        $safeName = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $registration->name);
        $filename = "Scholarship_Form_{$registration->registration_number}_{$safeName}.pdf";

        return $pdf->download($filename);
    }

    /**
     * Export participants list to Excel (.xls) or CSV with Division & District Geo hierarchy.
     */
    public function exportCsv(Request $request, EventCampaign $campaign)
    {
        $type = $request->input('type');
        $format = strtolower($request->input('format', ''));
        $targetDivision = is_scalar($request->input('division')) ? (string) $request->input('division') : null;

        // 1. Little Magazine Directory Export
        if ($type === 'littlemag') {
            return $this->exportLittleMag($request, $campaign, $format);
        }

        // 2. Division & District Wise Geo Database Export
        if ($type === 'geo' || ($format === 'excel' && $request->input('group_by') === 'division') || (!$type && !$campaign->isScholarship() && $request->filled('division'))) {
            return $this->exportGeoDatabase($request, $campaign, $targetDivision, $format ?: 'excel');
        }

        // 3. Scholarship applications: every answer needed to review and pay (default for scholarship campaigns)
        if ($type === 'scholarship' || ($campaign->isScholarship() && !$type)) {
            return $this->exportScholarship($request, $campaign);
        }

        // 4. Standard / General Participants Export
        $filters = CampaignFilter::query($request);
        $registrations = CampaignFilter::apply($campaign->registrations(), $filters, $this->conflictOption($campaign, $filters))->get();

        if ($request->input('group_by') === 'division') {
            $divisionPriority = [
                'রংপুর'    => 1,
                'ঢাকা'     => 2,
                'রাজশাহী'  => 3,
                'চট্টগ্রাম' => 4,
                'খুলনা'    => 5,
                'ময়মনসিংহ' => 6,
                'সিলেট'    => 7,
                'বরিশাল'   => 8,
            ];
            $registrations = $registrations->sortBy(function ($r) use ($divisionPriority) {
                $div = $r->resolved_division;
                $divPri = $divisionPriority[$div] ?? 99;
                $dist = $r->resolved_district;
                return sprintf('%02d_%s_%s_%07d', $divPri, $div, $dist, $r->id);
            });
        }

        // the columns that mean something for this kind of campaign
        $columns = [
            'নিবন্ধন নম্বর' => fn ($r) => $r->registration_number,
            ($campaign->isLibrary() ? 'পাঠাগার / আবেদনকারী' : 'নাম') => fn ($r) => $r->name,
            'মোবাইল' => fn ($r) => Csv::phone($r->phone),
            'ই-মেইল' => fn ($r) => $r->email,
            'বিভাগ' => fn ($r) => $r->resolved_division,
            'জেলা' => fn ($r) => $r->resolved_district,
            'উপজেলা / থানা' => fn ($r) => $r->resolved_thana,
            'ঠিকানা' => fn ($r) => $r->address,
            'ক্যাটাগরি' => fn ($r) => $campaign->isLibrary() ? ($r->form_data['library_type'] ?? '') : $r->resolved_category,
            'প্রতিষ্ঠান' => fn ($r) => $r->institution_or_org ?: ($r->designation_or_class ?? ''),
        ];
        if ($campaign->isWriter()) {
            $columns['পত্রিকা'] = fn ($r) => $r->magazine_name;
        }
        if ($campaign->has_fee_or_donation) {
            $columns += [
                'টাকা' => fn ($r) => Csv::n($r->amount_paid),
                'লেনদেন নম্বর' => fn ($r) => $r->transaction_id,
                'পেমেন্ট' => fn ($r) => $r->paymentLabel(),
            ];
        }
        $columns += [
            'অবস্থা' => fn ($r) => $r->statusLabel(),
            'নিবন্ধনের তারিখ' => fn ($r) => $r->created_at?->format('Y-m-d H:i'),
        ];

        return Csv::download('participants_' . $campaign->slug, array_keys($columns), (function () use ($registrations, $columns) {
            foreach ($registrations as $r) {
                yield array_map(fn ($c) => $c($r), array_values($columns));
            }
        })());
    }

    /**
     * Scholarship applications as CSV: identity, family, academic, payment account and the statement.
     */
    protected function exportScholarship(Request $request, EventCampaign $campaign)
    {
        $filename = "scholarship_applications_{$campaign->slug}_" . date('Y-m-d') . ".csv";
        $filters = CampaignFilter::query($request);
        $registrations = CampaignFilter::apply($campaign->registrations(), $filters, ['sort' => 'oldest'] + $this->conflictOption($campaign, $filters))->get();

        if ($request->input('group_by') === 'division') {
            $divisionPriority = [
                'রংপুর'    => 1,
                'ঢাকা'     => 2,
                'রাজশাহী'  => 3,
                'চট্টগ্রাম' => 4,
                'খুলনা'    => 5,
                'ময়মনসিংহ' => 6,
                'সিলেট'    => 7,
                'বরিশাল'   => 8,
            ];
            $registrations = $registrations->sortBy(function ($r) use ($divisionPriority) {
                $div = $r->resolved_division;
                $divPri = $divisionPriority[$div] ?? 99;
                $dist = $r->resolved_district;
                return sprintf('%02d_%s_%s_%07d', $divPri, $div, $dist, $r->id);
            });
        }

        // Cells that start with = + - @ would run as formulas in Excel; numbers keep their leading zeros as text.
        $safe = function ($v) {
            $v = is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE) : (string) $v;
            return preg_match('/^[=+\-@\r]/', $v) ? "'" . $v : $v;
        };
        $text = fn ($v) => ((string) $v) === '' ? '' : "\t" . $v;

        $columns = [
            'Application No' => fn ($r, $d) => $r->registration_number,
            'Status' => fn ($r, $d) => $r->status,
            'Name' => fn ($r, $d) => $r->name,
            'Division' => fn ($r, $d) => $r->resolved_division,
            'District' => fn ($r, $d) => $r->resolved_district,
            'Thana' => fn ($r, $d) => $r->resolved_thana ?: 'N/A',
            'Mobile' => fn ($r, $d) => $text($r->phone),
            'Email' => fn ($r, $d) => $d('email') ?: $r->email,
            'NID / Birth Reg' => fn ($r, $d) => $text($d('national_id')),
            'Gender' => fn ($r, $d) => $d('gender'),
            'Birth Date' => fn ($r, $d) => $d('birth_date'),
            'Father' => fn ($r, $d) => $d('father_name'),
            'Father Status' => fn ($r, $d) => $d('father_status'),
            'Father Occupation' => fn ($r, $d) => $d('father_occupation'),
            'Father Income' => fn ($r, $d) => $d('father_income'),
            'Father Mobile' => fn ($r, $d) => $text($d('father_phone')),
            'Mother' => fn ($r, $d) => $d('mother_name'),
            'Mother Status' => fn ($r, $d) => $d('mother_status'),
            'Mother Occupation' => fn ($r, $d) => $d('mother_occupation'),
            'Mother Income' => fn ($r, $d) => $d('mother_income'),
            'Mother Mobile' => fn ($r, $d) => $text($d('mother_phone')),
            'Guardian' => fn ($r, $d) => $d('guardian_name'),
            'Guardian Relation' => fn ($r, $d) => $d('guardian_relation'),
            'Guardian Income' => fn ($r, $d) => $d('guardian_income'),
            'Guardian Contact' => fn ($r, $d) => $text($d('guardian_phone')),
            'Annual Family Income' => fn ($r, $d) => $d('annual_income'),
            'Family Members' => fn ($r, $d) => $d('family_count'),
            'Earning Members' => fn ($r, $d) => $d('earning_count'),
            'Orphan Status' => fn ($r, $d) => $d('orphan_status'),
            'Disability' => fn ($r, $d) => $d('disability'),
            'Disability Category' => fn ($r, $d) => $d('disability_type'),
            'Disability Details' => fn ($r, $d) => $d('disability_details'),
            'Degree Applied' => fn ($r, $d) => $d('scholarship_degree'),
            'Current Year' => fn ($r, $d) => $d('current_year'),
            'Institute' => fn ($r, $d) => $d('college_name') ?: $r->institution_or_org,
            'Group' => fn ($r, $d) => $d('group'),
            'Subject' => fn ($r, $d) => $d('assigned_subject'),
            'Admission Roll' => fn ($r, $d) => $d('admission_roll'),
            'Merit Position' => fn ($r, $d) => $d('merit_position'),
            'Admission Fee' => fn ($r, $d) => $d('admission_fee'),
            'Monthly Fee' => fn ($r, $d) => $d('monthly_fee'),
            'Hostel Cost' => fn ($r, $d) => $d('hostel_cost'),
            'SSC (year / GPA)' => fn ($r, $d) => trim($d('ssc_year') . ' / ' . $d('ssc_gpa'), ' /'),
            'HSC (year / GPA)' => fn ($r, $d) => trim($d('hsc_year') . ' / ' . $d('hsc_gpa'), ' /'),
            'Honours (year / CGPA)' => fn ($r, $d) => trim($d('grad_year') . ' / ' . $d('grad_cgpa'), ' /'),
            'Masters (year / CGPA)' => fn ($r, $d) => trim($d('other_year') . ' / ' . $d('other_cgpa'), ' /'),
            'Received Joyee Before' => fn ($r, $d) => $d('prev_joyee'),
            'Previous Joyee Details' => fn ($r, $d) => collect($r->form_data['prev_scholarships'] ?? [])
                ->filter(fn ($x) => is_array($x) && array_filter($x))->map(fn ($x) => ($x['year'] ?? '') . ' x' . ($x['times'] ?? '') . ' = ' . ($x['amount'] ?? ''))->implode('; '),
            'Other Scholarship' => fn ($r, $d) => trim($d('other_scholarship') . ' ' . $d('other_scholarship_details')),
            'Books Read' => fn ($r, $d) => $d('books_read_count'),
            'Reading Habit' => fn ($r, $d) => $d('reading_habit'),
            'Book Names' => fn ($r, $d) => str_replace(["\r\n", "\n"], '; ', $d('books_read_names')),
            'Statement' => fn ($r, $d) => $d('scholarship_reason'),
            'Pay Method' => fn ($r, $d) => $d('pay_method'),
            'Account Owner' => fn ($r, $d) => $d('pay_account_owner'),
            'Account Holder' => fn ($r, $d) => $d('pay_account_name'),
            'Account / Wallet No' => fn ($r, $d) => $text($d('pay_account_no')),
            'Bank' => fn ($r, $d) => $d('pay_bank_name'),
            'Branch' => fn ($r, $d) => $d('pay_bank_branch'),
            'Permanent Address' => fn ($r, $d) => $d('permanent_address') ?: $r->address,
            'Present Address' => fn ($r, $d) => $d('present_address'),
            'Viva Marks' => fn ($r, $d) => $d('viva_total'),
            'Awarded' => fn ($r, $d) => ($r->status === 'selected' || !empty($r->form_data['is_scholarship_awarded'])) ? 'Yes' : '',
            'Submitted At' => fn ($r, $d) => $r->created_at->format('Y-m-d H:i:s'),
        ];

        $callback = function () use ($registrations, $columns, $safe) {
            $handle = fopen('php://output', 'w');
            fputs($handle, "\xEF\xBB\xBF");
            fputcsv($handle, array_keys($columns));
            foreach ($registrations as $r) {
                $d = fn ($k) => trim((string) (is_array($r->form_data[$k] ?? null) ? json_encode($r->form_data[$k], JSON_UNESCAPED_UNICODE) : ($r->form_data[$k] ?? '')));
                fputcsv($handle, array_map(fn ($c) => $safe($c($r, $d)), $columns));
            }
            fclose($handle);
        };

        return response()->stream($callback, 200, [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    /**
     * Export Little Magazine Editors Directory to CSV or Excel.
     */
    protected function exportLittleMag(Request $request, EventCampaign $campaign, string $format = 'csv')
    {
        $columns = ['নিবন্ধন নম্বর', 'পত্রিকা', 'সম্পাদক', 'সংখ্যা', 'বিভাগ', 'জেলা', 'উপজেলা / থানা', 'মোবাইল', 'ই-মেইল', 'অবস্থা', 'নিবন্ধনের তারিখ'];
        $filters = CampaignFilter::query($request);
        $ids = CampaignFilter::apply($campaign->registrations(), $filters, $this->conflictOption($campaign, $filters))->pluck('id')->flip();

        return Csv::download('littlemag_editors_' . $campaign->slug, $columns, CampaignAnalysis::littleMags($campaign)
            ->filter(fn ($r) => $ids->has($r->id))
            ->map(fn ($r) => [
                $r->registration_number, $r->magazine_name, $r->name, $r->magazine_issue_count, $r->resolved_division, $r->resolved_district,
                $r->resolved_thana, Csv::phone($r->phone), $r->email, $r->statusLabel(), $r->created_at?->format('Y-m-d H:i'),
            ]));
    }

    /**
     * Export participants arranged by Division, District, and Alphabetical Name order.
     */
    protected function exportGeoDatabase(Request $request, EventCampaign $campaign, ?string $targetDivision = null, string $format = 'excel')
    {
        $filters = CampaignFilter::query($request);
        $allCampaignRegistrations = CampaignFilter::apply($campaign->registrations()->with('user'), $filters, ['except' => ['division', 'district']] + $this->conflictOption($campaign, $filters))->get();

        // 1. Filter by specific division if requested
        if (!empty($targetDivision)) {
            $rawDiv = trim($targetDivision);
            $canonicalDiv = BangladeshGeo::normalizeDivision($rawDiv) ?: $rawDiv;
            $divVariants = BangladeshGeo::getVariants($canonicalDiv);

            $divDistricts = BangladeshGeo::DIVISIONS[$canonicalDiv] ?? [];
            $allDistVariants = [];
            foreach ($divDistricts as $dName) {
                $allDistVariants = array_merge($allDistVariants, BangladeshGeo::getVariants($dName));
            }
            $allDistVariants = array_values(array_unique(array_filter($allDistVariants)));

            $allCampaignRegistrations = $allCampaignRegistrations->filter(function ($reg) use ($canonicalDiv, $divVariants, $allDistVariants) {
                $rDiv = $reg->resolved_division;
                if ($rDiv === $canonicalDiv || in_array($rDiv, $divVariants, true)) {
                    return true;
                }
                $rDist = $reg->resolved_district;
                if (in_array($rDist, $allDistVariants, true)) {
                    return true;
                }
                return false;
            });
        }

        // 2. Filter by specific district if requested
        if ($request->filled('district')) {
            $rawDst = trim($request->district);
            $canonicalDst = BangladeshGeo::normalizeDistrict($rawDst) ?: $rawDst;
            $dstVariants = BangladeshGeo::getVariants($canonicalDst);

            $allCampaignRegistrations = $allCampaignRegistrations->filter(function ($reg) use ($canonicalDst, $dstVariants) {
                $rDist = $reg->resolved_district;
                return $rDist === $canonicalDst || in_array($rDist, $dstVariants, true);
            });
        }

        // 3. Little Magazine filter if requested
        if ($request->boolean('is_littlemag')) {
            $allCampaignRegistrations = $allCampaignRegistrations->filter(fn($r) => $r->isLittleMagEditor());
        }

        // 4. Build Division -> District -> Participants structure
        $geoDatabase = [];
        foreach ($allCampaignRegistrations as $reg) {
            $div = $reg->resolved_division;
            $dist = $reg->resolved_district;

            if (!isset($geoDatabase[$div])) {
                $geoDatabase[$div] = [];
            }
            if (!isset($geoDatabase[$div][$dist])) {
                $geoDatabase[$div][$dist] = collect();
            }
            $geoDatabase[$div][$dist]->push($reg);
        }

        // If target division was requested but had no registrations, create empty placeholder
        if (!empty($targetDivision) && empty($geoDatabase)) {
            $canonicalDiv = BangladeshGeo::normalizeDivision($targetDivision) ?: $targetDivision;
            $geoDatabase[$canonicalDiv] = [];
        }

        // Sort Divisions alphabetically (Bengali Unicode collation)
        uksort($geoDatabase, function ($a, $b) {
            if ($a === 'অনির্ধারিত বিভাগ') return 1;
            if ($b === 'অনির্ধারিত বিভাগ') return -1;
            return strcmp($a, $b);
        });

        // Within each Division, sort Districts alphabetically, and Participants alphabetically by name
        foreach ($geoDatabase as $divName => $districts) {
            uksort($geoDatabase[$divName], function ($a, $b) {
                if ($a === 'অনির্ধারিত জেলা') return 1;
                if ($b === 'অনির্ধারিত জেলা') return -1;
                return strcmp($a, $b);
            });

            foreach ($geoDatabase[$divName] as $dName => $participants) {
                $geoDatabase[$divName][$dName] = $participants->sort(function ($a, $b) {
                    return strcmp(trim($a->name), trim($b->name));
                })->values();
            }
        }

        if ($format === 'csv') {
            return $this->exportGeoCsv($campaign, $geoDatabase, $targetDivision);
        }

        return $this->exportGeoExcel($campaign, $geoDatabase, $targetDivision);
    }

    /**
     * Generate structured Microsoft Excel (.xls XML Spreadsheet 2003) workbook with Division sheets, District headers, and alphabetical participants.
     */
    protected function exportGeoExcel(EventCampaign $campaign, array $geoDatabase, ?string $targetDivision = null)
    {
        $campaignSlug = Str::slug($campaign->slug ?: 'campaign');
        $divisionSlug = $targetDivision ? Str::slug($targetDivision) : 'all_divisions';
        $filename = "geo_participants_{$campaignSlug}_{$divisionSlug}_" . date('Y-m-d') . ".xls";

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<?mso-application progid="Excel.Sheet"?>' . "\n";
        $xml .= '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"' . "\n";
        $xml .= ' xmlns:o="urn:schemas-microsoft-com:office:office"' . "\n";
        $xml .= ' xmlns:x="urn:schemas-microsoft-com:office:excel"' . "\n";
        $xml .= ' xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet"' . "\n";
        $xml .= ' xmlns:html="http://www.w3.org/TR/REC-html40">' . "\n";

        $xml .= ' <DocumentProperties xmlns="urn:schemas-microsoft-com:office:office">' . "\n";
        $xml .= '  <Author>ideaabd</Author>' . "\n";
        $xml .= '  <Title>' . $this->xmlSafe($campaign->title) . '</Title>' . "\n";
        $xml .= '  <Created>' . date('Y-m-d\TH:i:s\Z') . '</Created>' . "\n";
        $xml .= '  <Company>ideaabd</Company>' . "\n";
        $xml .= ' </DocumentProperties>' . "\n";

        $xml .= ' <Styles>' . "\n";
        $xml .= '  <Style ss:ID="Default" ss:Name="Normal"><Alignment ss:Vertical="Center"/><Font ss:FontName="Segoe UI, Kalpurush, Arial" ss:Size="10" ss:Color="#0F172A"/></Style>' . "\n";
        $xml .= '  <Style ss:ID="TitleBanner"><Alignment ss:Horizontal="Left" ss:Vertical="Center"/><Font ss:FontName="Segoe UI, Kalpurush, Arial" ss:Size="13" ss:Bold="1" ss:Color="#FFFFFF"/><Interior ss:Color="#0F766E" ss:Pattern="Solid"/></Style>' . "\n";
        $xml .= '  <Style ss:ID="SubtitleBanner"><Alignment ss:Horizontal="Left" ss:Vertical="Center"/><Font ss:FontName="Segoe UI, Kalpurush, Arial" ss:Size="9.5" ss:Color="#E2E8F0"/><Interior ss:Color="#115E59" ss:Pattern="Solid"/></Style>' . "\n";
        $xml .= '  <Style ss:ID="DistrictBanner"><Alignment ss:Horizontal="Left" ss:Vertical="Center"/><Font ss:FontName="Segoe UI, Kalpurush, Arial" ss:Size="11" ss:Bold="1" ss:Color="#14532D"/><Interior ss:Color="#DCFCE7" ss:Pattern="Solid"/><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#86EFAC"/><Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#86EFAC"/></Borders></Style>' . "\n";
        $xml .= '  <Style ss:ID="TableHeader"><Alignment ss:Horizontal="Center" ss:Vertical="Center"/><Font ss:FontName="Segoe UI, Kalpurush, Arial" ss:Size="10" ss:Bold="1" ss:Color="#FFFFFF"/><Interior ss:Color="#1E293B" ss:Pattern="Solid"/><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#475569"/><Border ss:Position="Left" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#475569"/><Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#475569"/><Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#475569"/></Borders></Style>' . "\n";
        $xml .= '  <Style ss:ID="CellLeft"><Alignment ss:Horizontal="Left" ss:Vertical="Center"/><Font ss:FontName="Segoe UI, Kalpurush, Arial" ss:Size="9.5"/><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/><Border ss:Position="Left" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/><Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/><Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/></Borders></Style>' . "\n";
        $xml .= '  <Style ss:ID="CellCenter"><Alignment ss:Horizontal="Center" ss:Vertical="Center"/><Font ss:FontName="Segoe UI, Kalpurush, Arial" ss:Size="9.5"/><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/><Border ss:Position="Left" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/><Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/><Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/></Borders></Style>' . "\n";
        $xml .= '  <Style ss:ID="DistrictSummary"><Alignment ss:Horizontal="Right" ss:Vertical="Center"/><Font ss:FontName="Segoe UI, Kalpurush, Arial" ss:Size="10" ss:Bold="1" ss:Color="#065F46"/><Interior ss:Color="#F0FDF4" ss:Pattern="Solid"/><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#86EFAC"/><Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#86EFAC"/></Borders></Style>' . "\n";
        $xml .= '  <Style ss:ID="DivisionSummary"><Alignment ss:Horizontal="Center" ss:Vertical="Center"/><Font ss:FontName="Segoe UI, Kalpurush, Arial" ss:Size="11" ss:Bold="1" ss:Color="#FFFFFF"/><Interior ss:Color="#0F766E" ss:Pattern="Solid"/></Style>' . "\n";
        $xml .= ' </Styles>' . "\n";

        // Generate a Worksheet for each division
        foreach ($geoDatabase as $divName => $districts) {
            $divTotal = 0;
            foreach ($districts as $participants) {
                $divTotal += $participants->count();
            }
            $cleanName = preg_replace('/[\\\\\\/?*[\\]:]/', '', $divName . ($divName !== 'অনির্ধারিত বিভাগ' ? ' বিভাগ' : ''));
            $sheetTitle = mb_substr($cleanName, 0, 30);

            $xml .= ' <Worksheet ss:Name="' . $this->xmlSafe($sheetTitle) . '">' . "\n";
            $xml .= '  <Table>' . "\n";
            $xml .= '   <Column ss:Width="45"/>' . "\n";   // SL
            $xml .= '   <Column ss:Width="165"/>' . "\n";  // Name
            $xml .= '   <Column ss:Width="150"/>' . "\n";  // Category / Magazine
            $xml .= '   <Column ss:Width="95"/>' . "\n";   // District
            $xml .= '   <Column ss:Width="105"/>' . "\n";  // Thana
            $xml .= '   <Column ss:Width="180"/>' . "\n";  // Address
            $xml .= '   <Column ss:Width="105"/>' . "\n";  // Phone
            $xml .= '   <Column ss:Width="150"/>' . "\n";  // Email
            $xml .= '   <Column ss:Width="95"/>' . "\n";   // Reg No
            $xml .= '   <Column ss:Width="85"/>' . "\n";   // Payment
            $xml .= '   <Column ss:Width="80"/>' . "\n";   // Status
            $xml .= '   <Column ss:Width="120"/>' . "\n";  // Registered At

            // Division Title Row
            $xml .= '   <Row ss:Height="28">' . "\n";
            $xml .= '    <Cell ss:MergeAcross="11" ss:StyleID="TitleBanner"><Data ss:Type="String">' . $this->xmlSafe($divName . ($divName !== 'অনির্ধারিত বিভাগ' ? ' বিভাগ' : '') . ' — অংশগ্রহণকারী ডাটাবেজ (মোট: ' . $divTotal . ' জন)') . '</Data></Cell>' . "\n";
            $xml .= '   </Row>' . "\n";

            // Subtitle Row
            $xml .= '   <Row ss:Height="20">' . "\n";
            $xml .= '    <Cell ss:MergeAcross="11" ss:StyleID="SubtitleBanner"><Data ss:Type="String">' . $this->xmlSafe('ইভেন্ট: ' . $campaign->title . ' | জেলা অনুসারে এবং নামের বর্ণাক্রমে (A-Z / ক-হ) সাজানো | ডাউনলোডের তারিখ: ' . date('d M, Y h:i A')) . '</Data></Cell>' . "\n";
            $xml .= '   </Row>' . "\n";

            if (empty($districts)) {
                $xml .= '   <Row ss:Height="24">' . "\n";
                $xml .= '    <Cell ss:MergeAcross="11" ss:StyleID="CellCenter"><Data ss:Type="String">এই বিভাগে এখনও কোনো অংশগ্রহণকারী নিবন্ধন করেনি।</Data></Cell>' . "\n";
                $xml .= '   </Row>' . "\n";
            }

            foreach ($districts as $distName => $participants) {
                $distCount = $participants->count();

                // District Banner Row
                $xml .= '   <Row ss:Height="24">' . "\n";
                $xml .= '    <Cell ss:MergeAcross="11" ss:StyleID="DistrictBanner"><Data ss:Type="String">' . $this->xmlSafe('▶ জেলা: ' . $distName . ($distName !== 'অনির্ধারিত জেলা' ? ' জেলা' : '') . ' (মোট অংশগ্রহণকারী: ' . $distCount . ' জন)') . '</Data></Cell>' . "\n";
                $xml .= '   </Row>' . "\n";

                // Column Header Row
                $xml .= '   <Row ss:Height="22">' . "\n";
                $headers = ['ক্রঃ', 'নাম (বর্ণানুক্রমে)', 'ক্যাটাগরি / সাহিত্য শাখা / পত্রিকা', 'জেলা', 'উপজেলা / থানা', 'ঠিকানা / গ্রাম', 'মোবাইল নম্বর', 'ইমেইল', 'রেজিস্ট্রেশন নং', 'পেমেন্ট অবস্থা', 'স্ট্যাটাস', 'নিবন্ধন তারিখ'];
                foreach ($headers as $h) {
                    $xml .= '    <Cell ss:StyleID="TableHeader"><Data ss:Type="String">' . $this->xmlSafe($h) . '</Data></Cell>' . "\n";
                }
                $xml .= '   </Row>' . "\n";

                // Data Rows (Sorted Alphabetically by Name)
                $sl = 1;
                foreach ($participants as $r) {
                    $cat = trim(($r->institution_or_org ?: ($r->form_data['author_category'] ?? '')) . ($r->magazine_name ? ' [পত্রিকা: ' . $r->magazine_name . ']' : ''));
                    $thana = $r->resolved_thana ?: ($r->thana ?: '—');
                    $addr = $r->address ?: ($r->form_data['perm_address'] ?? ($r->form_data['present_address'] ?? '—'));
                    $dateStr = $r->created_at ? $r->created_at->format('d/m/Y h:i A') : '—';

                    $xml .= '   <Row ss:Height="20">' . "\n";
                    $xml .= '    <Cell ss:StyleID="CellCenter"><Data ss:Type="Number">' . $sl++ . '</Data></Cell>' . "\n";
                    $xml .= '    <Cell ss:StyleID="CellLeft"><Data ss:Type="String">' . $this->xmlSafe($r->name) . '</Data></Cell>' . "\n";
                    $xml .= '    <Cell ss:StyleID="CellLeft"><Data ss:Type="String">' . $this->xmlSafe($cat ?: '—') . '</Data></Cell>' . "\n";
                    $xml .= '    <Cell ss:StyleID="CellCenter"><Data ss:Type="String">' . $this->xmlSafe($r->resolved_district) . '</Data></Cell>' . "\n";
                    $xml .= '    <Cell ss:StyleID="CellCenter"><Data ss:Type="String">' . $this->xmlSafe($thana) . '</Data></Cell>' . "\n";
                    $xml .= '    <Cell ss:StyleID="CellLeft"><Data ss:Type="String">' . $this->xmlSafe($addr) . '</Data></Cell>' . "\n";
                    $xml .= '    <Cell ss:StyleID="CellCenter"><Data ss:Type="String">' . $this->xmlSafe($r->phone) . '</Data></Cell>' . "\n";
                    $xml .= '    <Cell ss:StyleID="CellLeft"><Data ss:Type="String">' . $this->xmlSafe($r->email ?: '—') . '</Data></Cell>' . "\n";
                    $xml .= '    <Cell ss:StyleID="CellCenter"><Data ss:Type="String">' . $this->xmlSafe($r->registration_number) . '</Data></Cell>' . "\n";
                    $xml .= '    <Cell ss:StyleID="CellCenter"><Data ss:Type="String">' . $this->xmlSafe(ucfirst($r->payment_status)) . '</Data></Cell>' . "\n";
                    $xml .= '    <Cell ss:StyleID="CellCenter"><Data ss:Type="String">' . $this->xmlSafe(ucfirst($r->status)) . '</Data></Cell>' . "\n";
                    $xml .= '    <Cell ss:StyleID="CellCenter"><Data ss:Type="String">' . $this->xmlSafe($dateStr) . '</Data></Cell>' . "\n";
                    $xml .= '   </Row>' . "\n";
                }

                // District Summary Row
                $xml .= '   <Row ss:Height="20">' . "\n";
                $xml .= '    <Cell ss:MergeAcross="11" ss:StyleID="DistrictSummary"><Data ss:Type="String">' . $this->xmlSafe($distName . ' জেলার মোট: ' . $distCount . ' জন') . '</Data></Cell>' . "\n";
                $xml .= '   </Row>' . "\n";

                // Spacer Row
                $xml .= '   <Row ss:Height="10"><Cell ss:MergeAcross="11"><Data ss:Type="String"></Data></Cell></Row>' . "\n";
            }

            // Division Final Summary Row
            $xml .= '   <Row ss:Height="24">' . "\n";
            $xml .= '    <Cell ss:MergeAcross="11" ss:StyleID="DivisionSummary"><Data ss:Type="String">' . $this->xmlSafe('★ ' . $divName . ' বিভাগের সর্বমোট অংশগ্রহণকারী: ' . $divTotal . ' জন') . '</Data></Cell>' . "\n";
            $xml .= '   </Row>' . "\n";

            $xml .= '  </Table>' . "\n";
            $xml .= ' </Worksheet>' . "\n";
        }

        $xml .= '</Workbook>';

        $headers = [
            'Content-Type'        => 'application/vnd.ms-excel; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Cache-Control'       => 'max-age=0, no-cache, must-revalidate',
            'Pragma'              => 'public',
        ];

        return response($xml, 200, $headers);
    }

    /**
     * Generate structured CSV export grouped by Division & District with alphabetical name sorting.
     */
    protected function exportGeoCsv(EventCampaign $campaign, array $geoDatabase, ?string $targetDivision = null)
    {
        $campaignSlug = Str::slug($campaign->slug ?: 'campaign');
        $divisionSlug = $targetDivision ? Str::slug($targetDivision) : 'all_divisions';
        $filename = "geo_participants_{$campaignSlug}_{$divisionSlug}_" . date('Y-m-d') . ".csv";

        $headers = [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function () use ($campaign, $geoDatabase) {
            $handle = fopen('php://output', 'w');
            fputs($handle, "\xEF\xBB\xBF"); // UTF-8 BOM

            fputcsv($handle, [$campaign->title . ' — বিভাগ ও জেলা ভিত্তিক অংশগ্রহণকারী ডাটাবেজ']);
            fputcsv($handle, ['তৈরির তারিখ: ' . date('d M, Y h:i A') . ' | জেলা অনুসারে এবং নামের বর্ণাক্রমে (A-Z / ক-হ) সাজানো']);
            fputcsv($handle, []);

            foreach ($geoDatabase as $divName => $districts) {
                $divTotal = 0;
                foreach ($districts as $pList) {
                    $divTotal += $pList->count();
                }

                fputcsv($handle, ["================== {$divName} বিভাগ (মোট: {$divTotal} জন) =================="]);
                fputcsv($handle, []);

                foreach ($districts as $distName => $participants) {
                    $distCount = $participants->count();
                    fputcsv($handle, ["--- জেলা: {$distName} (মোট: {$distCount} জন) ---"]);
                    fputcsv($handle, [
                        'ক্রঃ নং',
                        'নাম (বর্ণানুক্রমে)',
                        'ক্যাটাগরি / সাহিত্য শাখা / পত্রিকা',
                        'বিভাগ',
                        'জেলা',
                        'উপজেলা / থানা',
                        'ঠিকানা / গ্রাম',
                        'মোবাইল নম্বর',
                        'ইমেইল',
                        'রেজিস্ট্রেশন নং',
                        'পেমেন্ট অবস্থা',
                        'অনুমোদন অবস্থা',
                        'নিবন্ধনের তারিখ',
                    ]);

                    $sl = 1;
                    foreach ($participants as $r) {
                        $cat = trim(($r->institution_or_org ?: ($r->form_data['author_category'] ?? '')) . ($r->magazine_name ? ' [পত্রিকা: ' . $r->magazine_name . ']' : ''));
                        $thana = $r->resolved_thana ?: ($r->thana ?: '—');
                        $addr = $r->address ?: ($r->form_data['perm_address'] ?? ($r->form_data['present_address'] ?? '—'));

                        fputcsv($handle, array_map([Csv::class, 'cell'], [
                            $sl++,
                            $r->name,
                            $cat ?: '—',
                            $r->resolved_division,
                            $r->resolved_district,
                            $thana,
                            $addr,
                            $r->phone,
                            $r->email ?: '—',
                            $r->registration_number,
                            $r->paymentLabel(),
                            $r->statusLabel(),
                            $r->created_at ? $r->created_at->format('Y-m-d H:i:s') : '—',
                        ]));
                    }

                    fputcsv($handle, ["{$distName} জেলার মোট অংশগ্রহণকারী: {$distCount} জন"]);
                    fputcsv($handle, []);
                }

                fputcsv($handle, ["★ {$divName} বিভাগের সর্বমোট অংশগ্রহণকারী: {$divTotal} জন"]);
                fputcsv($handle, []);
                fputcsv($handle, []);
            }

            fclose($handle);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * XML string safe escaper for XML Spreadsheet.
     */
    protected function xmlSafe(?string $str): string
    {
        if ($str === null || $str === '') {
            return '';
        }
        return htmlspecialchars((string) $str, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    /**
     * Comprehensive Form & Logo Customizer Studio update handler.
     */
    public function updateFormCustomizer(Request $request, EventCampaign $campaign)
    {
        $request->validate([
            'logo_image'           => 'nullable|file|mimes:jpeg,png,jpg,webp,svg,gif,bmp|max:8192',
            'title'                => 'sometimes|required|string|max:255',
            'badge_text'           => 'nullable|string|max:50',
            'short_description'    => 'nullable|string|max:500',
            'success_message'      => 'nullable|string|max:500',
            'form_venue'           => 'nullable|string|max:200',
            'form_date'            => 'nullable|string|max:120',
            'form_org'             => 'nullable|string|max:200',
            'form_subhead'         => 'nullable|string|max:200',
            'form_copy_tag'        => 'nullable|string|max:60',
            'form_notice_text'     => 'nullable|string|max:1000',
            'theme_color'          => ['nullable', self::COLOR],
            'form_border_color'    => ['nullable', self::COLOR],
            'form_bg_label'        => ['nullable', self::COLOR],
            'logo_border_color'    => ['nullable', self::COLOR],
            'fee_amount'           => 'nullable|numeric|min:0|max:9999999',
            'payment_instructions' => 'nullable|string|max:2000',
            'max_participants'     => 'nullable|integer|min:0|max:1000000',
            'ends_at'              => 'nullable|date',
        ], self::MESSAGES);
        $formSettings = is_array($campaign->form_settings) ? $campaign->form_settings : [];
        $drop = [];   // replaced files, removed only after the settings are saved

        // 1. Logo: one file, whichever page set it before
        if ($request->boolean('remove_logo')) {
            array_push($drop, $formSettings['logo_image'] ?? null, $formSettings['logo_url'] ?? null);
            unset($formSettings['logo_image'], $formSettings['logo_url']);
        } elseif ($request->hasFile('logo_image')) {
            $path = CampaignFiles::store($request->file('logo_image'), 'campaigns/logos');
            array_push($drop, $formSettings['logo_image'] ?? null, $formSettings['logo_url'] ?? null);
            unset($formSettings['logo_url']);
            $formSettings['logo_image'] = $path;
        }

        // 2. Logo Dimensions (Width & Height), Shape, Border, Position, Fit & Background
        $only = $request->filled('logo_size') && !$request->filled('logo_width') && !$request->filled('logo_height');
        foreach (['logo_width' => EventCampaign::LOGO_MAX_WIDTH, 'logo_height' => EventCampaign::LOGO_MAX_HEIGHT] as $key => $max) {
            if ($only || $request->filled($key)) {
                $formSettings[$key] = max(EventCampaign::LOGO_MIN, min($max, (int) $request->input($only ? 'logo_size' : $key)));
            }
        }
        if (!empty($formSettings['logo_height'])) {
            $formSettings['logo_size'] = $formSettings['logo_height'];
        }
        if ($request->has('logo_fit')) {
            $formSettings['logo_fit'] = in_array($request->logo_fit, ['contain', 'cover', 'fill', 'scale-down'], true) ? $request->logo_fit : 'contain';
        }
        if ($request->has('logo_shape')) {
            $formSettings['logo_shape'] = in_array($request->logo_shape, ['default', 'circle', 'rounded', 'square'], true) ? $request->logo_shape : 'default';
        }
        if ($request->has('logo_border_width')) {
            $formSettings['logo_border_width'] = max(0, min(10, intval($request->logo_border_width)));
        }
        if ($request->filled('logo_border_color')) {
            $formSettings['logo_border_color'] = trim($request->logo_border_color);
        }
        if ($request->filled('emblem_icon')) {
            $formSettings['emblem_icon'] = isset(EventCampaign::EMBLEMS[$request->emblem_icon]) ? $request->emblem_icon : $campaign->defaultEmblem();
        }
        if ($request->has('logo_offset_x')) {
            $formSettings['logo_offset_x'] = max(-150, min(150, intval($request->logo_offset_x)));
        }
        if ($request->has('logo_offset_y')) {
            $formSettings['logo_offset_y'] = max(-150, min(150, intval($request->logo_offset_y)));
        }
        if ($request->has('logo_bg')) {
            $formSettings['logo_bg'] = in_array($request->logo_bg, ['transparent', 'white', '#ffffff', '#000000'], true) ? $request->logo_bg : 'transparent';
        }

        // 3. Form Header and Letterhead Text Fields
        if ($request->has('form_venue')) {
            $formSettings['form_venue'] = trim($request->input('form_venue'));
        }
        if ($request->has('form_date')) {
            $formSettings['form_date'] = trim($request->input('form_date'));
        }
        if ($request->has('form_org')) {
            $formSettings['form_org'] = trim($request->input('form_org'));
        }
        if ($request->has('form_copy_tag')) {
            $formSettings['form_copy_tag'] = trim($request->input('form_copy_tag'));
        }
        if ($request->has('form_subhead')) {
            $formSettings['form_subhead'] = trim($request->input('form_subhead'));
        }

        // 4. Color Palette & Typography
        if ($request->filled('theme_color')) {
            $formSettings['theme_color'] = trim($request->input('theme_color'));
            $campaign->theme_color = $formSettings['theme_color'];
        }
        if ($request->filled('form_border_color')) {
            $formSettings['form_border_color'] = trim($request->input('form_border_color'));
        }
        if ($request->filled('form_bg_label')) {
            $formSettings['form_bg_label'] = trim($request->input('form_bg_label'));
        }
        if ($request->filled('font_family')) {
            $formSettings['font_family'] = in_array($request->input('font_family'), EventCampaign::FORM_FONTS, true) ? $request->input('font_family') : EventCampaign::FORM_FONTS[0];
        }

        // 5. Notice / Announcement Banner
        if ($request->has('form_notice_active')) {   // a form without this switch leaves the notice as it is
            $formSettings['form_notice_active'] = $request->boolean('form_notice_active');
        }
        if ($request->has('form_notice_text')) {
            $formSettings['form_notice_text'] = trim($request->input('form_notice_text'));
        }
        if ($request->filled('form_notice_type')) {
            $formSettings['form_notice_type'] = in_array($request->form_notice_type, ['info', 'warning', 'danger', 'success'], true) ? $request->form_notice_type : 'info';
        }

        // 6. Categories Management
        if ($request->has('categories')) {
            $cats = $request->input('categories');
            if (is_string($cats)) {
                $decoded = json_decode($cats, true);
                $cats = is_array($decoded) ? $decoded : array_filter(array_map('trim', explode("\n", $cats)));
            }
            if (is_array($cats)) {
                $cleanCats = [];
                foreach ($cats as $cat) {
                    $cat = trim(is_array($cat) ? ($cat['name'] ?? '') : $cat);
                    $cat = Str::limit(strip_tags($cat), 100, '');
                    if ($cat !== '' && count($cleanCats) < 60 && !in_array($cat, $cleanCats, true)) {
                        $cleanCats[] = $cat;
                    }
                }
                $formSettings['categories'] = $cleanCats;
            }
        }

        // 7. Field Toggles
        if ($request->has('photo_required')) {
            $formSettings['photo_required'] = in_array($request->photo_required, ['required', 'optional', 'hidden'], true) ? $request->photo_required : 'required';
        }
        if ($request->has('enable_intl_address')) {
            $formSettings['enable_intl_address'] = $request->boolean('enable_intl_address');
        }
        if ($request->has('enable_notable_books')) {
            $formSettings['enable_notable_books'] = $request->boolean('enable_notable_books');
        }
        if ($request->has('enable_magazine')) {
            $formSettings['enable_magazine'] = $request->boolean('enable_magazine');
        }
        if ($request->has('enable_literary_info')) {
            $formSettings['enable_literary_info'] = $request->boolean('enable_literary_info');
        }
        if ($request->has('enable_signature')) {
            $formSettings['enable_signature'] = $request->boolean('enable_signature');
        }
        if ($request->has('requires_approval')) {
            $formSettings['requires_approval'] = $request->boolean('requires_approval');
        }

        // 8. Direct Campaign Attributes Update
        if ($request->filled('title')) {
            $campaign->title = trim($request->input('title'));
        }
        if ($request->has('badge_text')) {
            $campaign->badge_text = trim($request->input('badge_text'));
        }
        if ($request->has('short_description')) {
            $campaign->short_description = trim($request->input('short_description'));
        }
        if ($request->has('success_message')) {
            $campaign->success_message = trim($request->input('success_message'));
        }
        if ($request->has('is_active')) {
            $campaign->is_active = $request->boolean('is_active');
        }
        if ($request->has('has_fee_or_donation')) {
            $campaign->has_fee_or_donation = $request->boolean('has_fee_or_donation');
        }
        if ($request->has('fee_amount')) {
            $campaign->fee_amount = max(0, (float) $request->input('fee_amount', 0));
        }
        if ($request->has('payment_instructions')) {
            $campaign->payment_instructions = trim($request->input('payment_instructions'));
        }
        if ($request->filled('max_participants')) {
            $campaign->max_participants = intval($request->input('max_participants')) > 0 ? intval($request->input('max_participants')) : null;
        } elseif ($request->has('max_participants')) {
            $campaign->max_participants = null;
        }
        if ($request->filled('ends_at')) {
            $campaign->ends_at = $request->input('ends_at');
        } elseif ($request->has('ends_at')) {
            $campaign->ends_at = null;
        }

        $campaign->form_settings = $formSettings;
        $campaign->save();
        array_map([CampaignFiles::class, 'drop'], $drop);

        $logoUrl = $campaign->formLogoUrl();

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success'       => true,
                'message'       => 'ফরমের সাজ সংরক্ষণ হয়েছে।',
                'logo_url'      => $logoUrl,
                'logo_size'     => $campaign->logoLook()['height'],
                'logo_look'     => $campaign->logoLook(),
                'title'         => $campaign->title,
                'badge_text'    => $campaign->badge_text,
                'form_venue'    => $formSettings['form_venue'] ?? '',
                'form_date'     => $formSettings['form_date'] ?? '',
                'form_org'      => $formSettings['form_org'] ?? '',
                'form_copy_tag' => $formSettings['form_copy_tag'] ?? '',
                'theme_color'   => $campaign->theme_color,
                'form_settings' => $campaign->form_settings,
            ]);
        }

        return back()->with('success', 'ফরমের সাজ সংরক্ষণ হয়েছে।');
    }

    /**
     * Update campaign logo and size settings (alias for updateFormCustomizer)
     */
    public function updateLogoSettings(Request $request, EventCampaign $campaign)
    {
        return $this->updateFormCustomizer($request, $campaign);
    }

    /** Ids behind "has a mismatch", looked up only when that filter is on. */
    private function conflictOption(EventCampaign $campaign, array $filters): array
    {
        return empty($filters['has_conflict']) ? [] : ['conflicts' => CampaignAnalysis::for($campaign)['conflictIds']];
    }

    /**
     * One-command clean printing for all registered participants.
     */
    public function printAll(Request $request, EventCampaign $campaign)
    {
        $campaign->loadCount('registrations');
        // approved people only unless the page asks for others; the print says so
        $currentStatus = (string) $request->input('status', 'approved') ?: 'approved';
        $filters = $request->input('type') === 'littlemag' ? ['is_littlemag' => '1'] + CampaignFilter::query($request) : CampaignFilter::query($request);
        $rawRegistrations = CampaignFilter::apply($campaign->registrations(), $filters, ['status' => 'approved'] + $this->conflictOption($campaign, $filters))->get();
        $totalCount = $rawRegistrations->count();
        $isLittleMagOnly = $request->boolean('is_littlemag') || $request->input('type') === 'littlemag';

        // Grouping determination (default: category for writer events or when filtered by category, division otherwise)
        $groupBy = $request->input('group_by');
        if (!$groupBy) {
            $groupBy = ($request->filled('category') || $request->input('by') === 'category' || $campaign->isWriter()) ? 'category' : 'division';
        }

        // Canonical division display priority
        $divisionPriority = [
            'রংপুর'    => 1,
            'ঢাকা'     => 2,
            'রাজশাহী'  => 3,
            'চট্টগ্রাম' => 4,
            'খুলনা'    => 5,
            'ময়মনসিংহ' => 6,
            'সিলেট'    => 7,
            'বরিশাল'   => 8,
        ];

        // Canonical category display priority for literary events
        $categoryPriority = [
            'কবি'                => 1,
            'ছড়াকার'              => 2,
            'কথাসাহিত্যিক'        => 3,
            'গল্পকার'             => 4,
            'উপন্যাসিক'           => 5,
            'প্রাবন্ধিক'          => 6,
            'গবেষক'               => 7,
            'অনুবাদক'             => 8,
            'নাট্যকার'            => 9,
            'লিটিলম্যাগ সম্পাদক'   => 10,
            'সম্পাদক'             => 11,
            'প্রকাশক'             => 12,
            'শিল্পী'              => 13,
            'চিত্রশিল্পী'          => 14,
            'আবৃত্তিশিল্পী'         => 15,
            'সংগঠক'               => 16,
            'সাধারণ অংশগ্রহণকারী' => 90,
            'অনির্ধারিত ক্যাটাগরি' => 99,
        ];

        if ($groupBy === 'category') {
            $groupedRegistrations = $rawRegistrations->groupBy(function ($reg) {
                return $reg->resolved_category ?: 'অনির্ধারিত ক্যাটাগরি';
            })->sortBy(function ($regs, $catName) use ($categoryPriority) {
                return $categoryPriority[$catName] ?? 50;
            });
            $allRegistrations = $groupedRegistrations->flatten(1);
        } else {
            // Group by Division, then by District within each Division
            $groupedRegistrations = $rawRegistrations->groupBy(function ($reg) {
                return $reg->resolved_division ?: 'অনির্ধারিত বিভাগ';
            })->sortBy(function ($regs, $divName) use ($divisionPriority) {
                return $divisionPriority[$divName] ?? 99;
            })->map(function ($divRegs, $divName) {
                return $divRegs->groupBy(function ($reg) {
                    return $reg->resolved_district ?: 'অনির্ধারিত জেলা';
                })->sortBy(function ($distRegs, $distName) use ($divName) {
                    if ($distName === $divName) return 1; // Divisional HQ district first
                    if ($distName === 'অনির্ধারিত জেলা') return 99;
                    return 10;
                }, SORT_REGULAR);
            });
            $allRegistrations = $groupedRegistrations->flatten(2);
        }

        return view('admin.event_campaigns.print_all', compact(
            'campaign',
            'allRegistrations',
            'groupedRegistrations',
            'totalCount',
            'isLittleMagOnly',
            'groupBy',
            'currentStatus'
        ));
    }

    /**
     * Download or Print All Participant Invitation Cards in 1 Click (Batch PNG / ZIP / PDF).
     */
    public function downloadAllCards(Request $request, EventCampaign $campaign)
    {
        $campaign->loadCount('registrations');
        $filters = $request->input('type') === 'littlemag' ? ['is_littlemag' => '1'] + CampaignFilter::query($request) : CampaignFilter::query($request);
        $status = (string) $request->input('status', 'approved') ?: 'approved';
        $registrations = CampaignFilter::apply($campaign->registrations(), $filters, ['status' => 'approved', 'sort' => 'reg_no'] + $this->conflictOption($campaign, $filters))->get();
        $totalCount = $registrations->count();

        // Card Design Customizer Settings
        $cardDesign = $campaign->form_settings['card_design'] ?? [];

        // Preload base64 background image to ensure zero-CORS canvas capture
        $bgImage = $cardDesign['bg_image'] ?? null;
        $bgDataUri = null;
        if (!empty($bgImage)) {
            try {
                if (\Illuminate\Support\Facades\Storage::disk('public')->exists($bgImage)) {
                    $m = \Illuminate\Support\Facades\Storage::disk('public')->mimeType($bgImage) ?: 'image/jpeg';
                    $c = \Illuminate\Support\Facades\Storage::disk('public')->get($bgImage);
                    $bgDataUri = 'data:' . $m . ';base64,' . base64_encode($c);
                }
            } catch (\Throwable $e) { \Illuminate\Support\Facades\Log::warning(__METHOD__ . ' suppressed error', ['error' => $e->getMessage()]); }
        }

        return view('admin.event_campaigns.download_all_cards', compact(
            'campaign',
            'registrations',
            'totalCount',
            'cardDesign',
            'bgDataUri',
            'status'
        ));
    }

    /**
     * Print or Download Food & Raffle Draw Coupons (w8in x h2in, 5 columns: Breakfast, Morning Snacks, Lunch, Afternoon Snacks, Raffle Draw).
     */
    public function printCoupons(Request $request, EventCampaign $campaign)
    {
        abort_if($campaign->isLibrary() || $campaign->isScholarship(), 404);   // coupons are for people who come to an event
        $campaign->loadCount('registrations');

        $isGuest = $request->boolean('guest') || $request->input('type') === 'guest';
        $guestCount = max(1, min(500, intval($request->input('count', $request->input('guest_count', 25)))));
        $guestPrefix = trim($request->input('prefix', 'G'));

        // Total count of approved registrations for tab badge
        $approvedCount = $campaign->registrations()
            ->whereIn('status', CampaignFilter::APPROVED)
            ->count();

        if ($isGuest) {
            $currentStatus = 'guest';
            $guestList = collect();
            for ($i = 1; $i <= $guestCount; $i++) {
                $padNum = sprintf('%03d', $i);
                $cardNo = ($guestPrefix ? $guestPrefix . '-' : '') . $padNum;
                $guestObj = new \stdClass();
                $guestObj->id = 'guest_' . $i;
                $guestObj->is_guest = true;
                $guestObj->registration_number = $cardNo;
                $guestObj->name = 'সম্মানিত অতিথি';
                $guestObj->phone = '';
                $guestObj->designation_or_class = 'আমন্ত্রিত অতিথি';
                $guestObj->resolved_category = 'গেস্ট ডেলিগেট';
                $guestObj->card_display = $padNum;
                $guestObj->card_no_formatted = $cardNo;
                $guestList->push($guestObj);
            }
            $registrations = $guestList;
            $totalCount = $registrations->count();
            $registrationChunks = $registrations->chunk(5);
        } else {
            // Food & Raffle coupons are strictly for approved participants (pending registrations are excluded)
            $currentStatus = 'approved';
            $filters = ['status' => 'approved'] + CampaignFilter::query($request);
            $registrations = CampaignFilter::apply($campaign->registrations(), $filters, ['sort' => 'reg_no'] + $this->conflictOption($campaign, $filters))->get();
            $totalCount = $registrations->count();

            // 5 strips per A4 sheet pagination grouping for clean print without overlapping
            $registrationChunks = $registrations->chunk(5);
        }

        return view('admin.event_campaigns.coupons', compact(
            'campaign',
            'registrations',
            'registrationChunks',
            'totalCount',
            'currentStatus',
            'isGuest',
            'guestCount',
            'guestPrefix',
            'approvedCount'
        ));
    }

    /**
     * Print or Download a single participant coupon strip (w8in x h2in, 5 columns).
     */
    public function printSingleCoupon(Request $request, EventRegistration $registration)
    {
        $campaign = $registration->campaign;
        abort_if(!$campaign || $campaign->isLibrary() || $campaign->isScholarship(), 404);
        if (!$registration->isApproved()) {
            abort(403, 'খাবার ও র‍্যাফেল ড্র কুপন শুধুমাত্র অনুমোদিত অংশগ্রহণকারীদের জন্য প্রযোজ্য।');
        }
        return view('admin.event_campaigns.single_coupon', compact('campaign', 'registration'));
    }

    /**
     * Send direct custom SMS to a participant.
     */
    public function sendCustomSms(Request $request, EventRegistration $registration)
    {
        $validated = $request->validate([
            'message' => 'required|string|max:1000',
        ]);

        $registration->loadMissing('campaign');
        $rawPhone = trim((string) $registration->phone);
        if (empty($rawPhone)) {
            $msg = 'অংশগ্রহণকারীর কোনো মোবাইল নম্বর পাওয়া যায়নি।';
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }
            return back()->with('error', $msg);
        }

        $phone = \App\Support\PhoneNormalizer::toE164($rawPhone) ?: preg_replace('/[^\d]/', '', $rawPhone);
        if (empty($phone) || strlen($phone) < 10) {
            $msg = "নম্বরটি সঠিক নয়: {$rawPhone}";
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }
            return back()->with('error', $msg);
        }

        if ($registration->campaign && ($why = CampaignSms::problem($registration->campaign, $validated['message']))) {
            return $this->reply($request, $why, [], false);
        }
        $finalMessage = CampaignSms::fill($registration, $validated['message']);

        try {
            $res = \App\Services\SmsService::send($phone, $finalMessage, [
                'source'   => 'admin',
                'purpose'  => 'campaign',
                'campaign' => 'Event Registration: ' . ($registration->registration_number ?? $registration->id),
            ]);

            if (!empty($res['success'])) {
                $successMsg = "এসএমএস সফলভাবে {$phone} নম্বরে পাঠানো হয়েছে।";
                if ($request->wantsJson() || $request->ajax()) {
                    return response()->json([
                        'success' => true,
                        'message' => $successMsg,
                    ]);
                }
                return back()->with('success', $successMsg);
            }

            $failMsg = !empty($res['message']) ? $res['message'] : 'এসএমএস গেটওয়ে রেসপন্স ব্যর্থ হয়েছে।';
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => $failMsg,
                ]);
            }
            return back()->with('error', $failMsg);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Event registration sendCustomSms error: ' . $e->getMessage(), [
                'registration_id' => $registration->id,
                'phone'           => $phone,
            ]);
            $errorMsg = 'এসএমএস পাঠানোতে সমস্যা: ' . \App\Support\SafeError::text($e);
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => $errorMsg,
                ]);
            }
            return back()->with('error', $errorMsg);
        }
    }

    /**
     * One-click conversion from Little Magazine Editor to Writer (লেখক).
     */
    public function convertToWriter(Request $request, EventRegistration $registration)
    {
        $formData = $registration->form_data ?? [];
        $targetCategory = $request->input('category', 'লেখক');
        
        $formData['author_category'] = $targetCategory;
        $formData['author_categories'] = [$targetCategory];
        // the magazine's name is kept aside: choosing the editor category again brings it back
        $formData = $this->putMagazineAside($formData, $formData);
        
        $updateData = [
            'form_data' => $formData,
        ];

        if ($registration->designation_or_class === 'সম্পাদক' || mb_strpos((string)$registration->designation_or_class, 'সম্পাদক') !== false) {
            $updateData['designation_or_class'] = $targetCategory;
        }

        $registration->update($updateData);

        $msg = "অংশগ্রহণকারী #{$registration->registration_number} ({$registration->name})-কে সফলভাবে '{$targetCategory}' ক্যাটাগরিতে স্থানান্তর করা হয়েছে।";

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success'      => true,
                'message'      => $msg,
                'registration' => $registration,
            ]);
        }

        return back()->with('success', $msg);
    }

    /**
     * Broadcast bulk dynamic update SMS to participants (Filtered, Selected, or All).
     */
    public function broadcastSms(Request $request, EventCampaign $campaign)
    {
        @set_time_limit(300);
        @ini_set('max_execution_time', '300');

        $validated = $request->validate([
            'message'               => 'required|string|max:1000',
            'target_group'          => 'required|string|in:all,confirmed,pending,selected,filtered,custom_ids',
            'selected_ids'          => 'nullable|string',
            'avoid_duplicate_phone' => 'nullable|boolean',
            'dry_run'               => 'nullable|boolean',
        ], ['message.required' => 'বার্তা লিখুন।', 'message.max' => 'বার্তা ১০০০ অক্ষরের মধ্যে রাখুন।', 'target_group.*' => 'কাদের পাঠাবেন, বেছে নিন।']);

        if ($why = CampaignSms::problem($campaign, $validated['message'])) {
            return $this->safeJsonError($why);
        }

        $query = $campaign->registrations();
        $group = $validated['target_group'];
        if ($group === 'custom_ids') {
            $ids = array_filter(array_map('intval', json_decode($validated['selected_ids'] ?? '[]', true) ?: []));
            if (!$ids) {
                return $this->safeJsonError('আগে তালিকা থেকে অন্তত একজনকে বেছে নিন।');
            }
            $query->whereIn('id', $ids);
        } elseif ($group === 'filtered') {
            // exactly the people the list shows with the filters now on
            $filters = CampaignFilter::query($request);
            CampaignFilter::apply($query, $filters, $this->conflictOption($campaign, $filters));
        } elseif ($group !== 'all') {
            CampaignFilter::status($query, $group);
        }

        $registrations = $query->get();

        if ($registrations->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'নির্বাচিত ফিল্টারে কোনো অংশগ্রহণকারী পাওয়া যায়নি।',
            ], 422);
        }

        $rawMessage = $validated['message'];
        $plan = CampaignSms::plan($registrations, $campaign, $rawMessage, $request->boolean('avoid_duplicate_phone', true));
        $messages = $plan['messages'];
        $failedCount = $plan['no_phone'];

        if (empty($messages)) {
            return $this->safeJsonError('এই তালিকায় ব্যবহার করার মতো কোনো মোবাইল নম্বর নেই।');
        }

        // what will go out, before anything does
        if ($request->boolean('dry_run')) {
            return response()->json([
                'success'    => true,
                'recipients' => count($messages),
                'parts'      => $plan['parts'],
                'no_phone'   => $plan['no_phone'],
                'repeated'   => $plan['repeated'],
                'sample'     => $messages[0]['message'],
                'message'    => Bn::num(count($messages)) . ' জনকে ' . Bn::num($plan['parts']) . 'টি এসএমএস যাবে।',
            ]);
        }

        $sentCount = $unsure = 0;
        if (str_contains($rawMessage, '{')) {   // every tag is filled for each person
            // Many-to-Many Bulk API (sent in fast batches of 100 per gateway request)
            $res = \App\Services\SmsService::sendManyToMany($messages, [
                'source'   => 'admin',
                'purpose'  => 'campaign',
                'campaign' => 'Event Campaign: ' . $campaign->title,
            ]);

            $unsure = intval($res['uncertain'] ?? 0);
            $sentCount = intval($res['total_sent'] ?? 0);
            $failedCount += (count($messages) - $sentCount);

            // Bulk refused outright: send one by one. Never when the gateway may already have taken them (it would send twice).
            if ($sentCount === 0 && $unsure === 0 && count($res['denied'] ?? []) < count($messages)) {
                foreach ($messages as $item) {
                    try {
                        $singleRes = \App\Services\SmsService::send($item['to'], $item['message'], [
                            'source'   => 'admin',
                            'purpose'  => 'campaign',
                            'campaign' => 'Event Campaign: ' . $campaign->title,
                        ]);
                        if (!empty($singleRes['success'])) {
                            $sentCount++;
                            $failedCount = max(0, $failedCount - 1);
                        }
                    } catch (\Throwable $e) {
                        // continue
                    }
                }
            }
        } else {
            // Identical message for all: One-to-Many API (100 numbers per comma-separated request)
            $phones = array_column($messages, 'to');
            $res = \App\Services\SmsService::sendOneToMany($phones, $rawMessage, [
                'source'   => 'admin',
                'purpose'  => 'campaign',
                'campaign' => 'Event Campaign: ' . $campaign->title,
            ]);

            $sentCount = intval($res['sent'] ?? 0);
            $unsure = intval($res['uncertain'] ?? 0);
            $failedCount += intval($res['failed'] ?? (count($phones) - $sentCount));
        }

        $failedCount = max(0, $failedCount - $unsure);
        $parts = [$sentCount > 0 ? Bn::num($sentCount) . ' জনকে বার্তা পাঠানো হয়েছে।' : ($unsure ? '' : 'বার্তা পাঠানো যায়নি।')];
        if ($unsure > 0) {
            $parts[] = Bn::num($unsure) . ' জনের খবর নিশ্চিত নয়: গেটওয়ে উত্তর দেয়নি, বার্তা গিয়ে থাকতে পারে। আবার পাঠানোর আগে এসএমএস তালিকা দেখুন।';
        }
        if ($failedCount > 0) {
            $parts[] = Bn::num($failedCount) . 'টি নম্বরে যায়নি।';
        }

        return response()->json([
            'success'         => $sentCount > 0,
            'message'         => trim(implode(' ', $parts)),
            'sent_count'      => $sentCount,
            'failed_count'    => $failedCount,
            'uncertain_count' => $unsure,
            'total_target'    => $registrations->count(),
        ]);
    }
}
