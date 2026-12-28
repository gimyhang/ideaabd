<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\SecurityAuditService;
use App\Support\PrivateDocs;
use App\Mail\UserApprovedMail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class RegistrationApprovalController extends Controller
{
    private const APPLICANT_ROLES = ['seller', 'publisher', 'author', 'buyer', 'customer'];
    use \App\Http\Controllers\Concerns\HasControllerUtilities;
    // Dedicated role-specific & approval queue endpoints for separate admin menu navigation
    public function authors(Request $request)
    {
        $request->merge(['type' => 'author']);
        return $this->index($request);
    }

    public function publishers(Request $request)
    {
        $request->merge(['type' => 'publisher']);
        return $this->index($request);
    }

    public function sellers(Request $request)
    {
        $request->merge(['type' => 'seller']);
        return $this->index($request);
    }

    public function customers(Request $request)
    {
        $request->merge(['type' => 'buyer']);
        return $this->index($request);
    }

    public function approvals(Request $request)
    {
        $request->merge(['status' => 'pending']);
        return $this->index($request);
    }

    // List all registrations with rich filtering & stats
    public function index(Request $request)
    {
        $allowedRoles = self::APPLICANT_ROLES;
        $query = User::whereIn('role', $allowedRoles)->with('appointmentLetter');

        $status = (string) $request->input('status');
        $type = (string) $request->input('type');
        $this->filterStatus($query, $status);
        $this->filterType($query, $type);
        $this->filterSearch($query, $request);

        // Sorting
        $sort = $request->input('sort', 'pending_first');
        match ($sort) {
            'latest'        => $query->latest('created_at'),
            'oldest'        => $query->oldest('created_at'),
            'name_asc'      => $query->orderBy('name', 'asc'),
            'name_desc'     => $query->orderBy('name', 'desc'),
            'pending_first' => $query->orderByRaw("CASE reg_status WHEN 'pending' THEN 0 WHEN 'approved' THEN 1 ELSE 2 END")->latest('created_at'),
            default         => $query->orderByRaw("CASE reg_status WHEN 'pending' THEN 0 WHEN 'approved' THEN 1 ELSE 2 END")->latest('created_at'),
        };

        if ($request->input('export') === 'csv') {
            return $this->exportCsv($query);
        }

        $perPage = in_array((int) $request->input('per_page'), [10, 20, 25, 50, 100], true) ? (int) $request->input('per_page') : 20;
        $registrations = $query->paginate($perPage)->withQueryString();

        // the boxes count what the search, dates and the other filter leave, so they agree with the list
        $scope = function (bool $withStatus, bool $withType) use ($request, $status, $type, $allowedRoles) {
            $q = User::whereIn('role', $allowedRoles);
            if ($withStatus) {
                $this->filterStatus($q, $status);
            }
            if ($withType) {
                $this->filterType($q, $type);
            }
            $this->filterSearch($q, $request);

            return $q;
        };
        $counts = [
            'all'      => $scope(false, true)->count(),
            'pending'  => $scope(false, true)->where('reg_status', 'pending')->count(),
            'approved' => $scope(false, true)->where('reg_status', 'approved')->count(),
            'rejected' => $scope(false, true)->where('reg_status', 'rejected')->count(),
        ];
        foreach (['customers' => 'buyer', 'authors' => 'author', 'publishers' => 'publisher', 'sellers' => 'seller'] as $key => $role) {
            $q = $scope(true, false);
            $this->filterType($q, $role);
            $counts[$key] = $q->count();
        }

        $assignableRoles = app(\App\Services\AdminAccessService::class)->getAllAssignableRoles();

        return view('admin.registrations.index', compact('registrations', 'counts', 'sort', 'perPage', 'assignableRoles'));
    }

    private function filterStatus($query, string $status): void
    {
        if ($status === '') {
            return;
        }
        // "preliminary" is a pending account whose appointment letter has been opened to the candidate
        if ($status === 'preliminary') {
            $query->where('reg_status', 'pending')->whereHas('appointmentLetter', fn ($q) => $q->whereNotNull('released_at'));
            return;
        }
        $query->where('reg_status', $status);
    }

    private function filterType($query, string $type): void
    {
        $roles = match ($type) {
            'author', 'publisher', 'seller' => [$type],
            'buyer', 'customer' => ['buyer', 'customer'],
            default => [],
        };
        if ($roles) {
            $query->where(fn ($q) => $q->whereIn('role', $roles)->orWhereIn('reg_type', $roles));
        }
    }

    private function filterSearch($query, Request $request): void
    {
        if ($request->filled('search')) {
            $term = trim($request->search);
            $query->where(function ($q) use ($term) {
                $q->where('name', 'like', '%' . $term . '%')
                    ->orWhere('email', 'like', '%' . $term . '%')
                    ->orWhere('phone', 'like', '%' . $term . '%')
                    ->orWhere('reg_data', 'like', '%' . $term . '%');
            });
        }
        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }
    }

    /** Every row the filters match, not only the page on screen. */
    private function exportCsv($query)
    {
        SecurityAuditService::log('REGISTRATIONS_EXPORTED', ['staff_id' => auth()->id(), 'rows' => (clone $query)->count()]);

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            $put = fn (array $row) => fputcsv($out, array_map(
                // a cell that starts like a formula must stay text in a spreadsheet
                fn ($v) => preg_match('/^\s*[=+@-]|^[\t\r\n]/', (string) $v) ? "'" . $v : (string) $v,
                $row
            ), ',', '"', '');
            $put(['আইডি', 'নাম', 'ভূমিকা', 'ইমেইল', 'ফোন', 'অবস্থা', 'অ্যাকাউন্ট', 'তারিখ']);
            foreach ($query->lazy(200) as $u) {
                $state = $u->reg_status === 'pending' && $u->appointmentLetter?->released_at ? 'preliminary' : $u->reg_status;
                $put([
                    $u->id, $u->name, $u->reg_type ?: $u->role, $u->email, $u->phone,
                    ['pending' => 'অপেক্ষমাণ', 'preliminary' => 'প্রাথমিক অনুমোদিত', 'approved' => 'অনুমোদিত', 'rejected' => 'বাতিল'][$state] ?? $state,
                    $u->is_active ? 'সক্রিয়' : 'নিষ্ক্রিয়',
                    $u->created_at?->format('Y-m-d H:i'),
                ]);
            }
            fclose($out);
        }, 'registrations_' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store, private']);
    }

    // Show individual registration detail page
    public function show(User $user)
    {
        $this->requireApplicant($user);
        $assignableRoles = app(\App\Services\AdminAccessService::class)->getAllAssignableRoles();
        return view('admin.registrations.show', compact('user', 'assignableRoles'));
    }

    // Edit individual registration detail page
    public function edit(User $user)
    {
        $assignableRoles = app(\App\Services\AdminAccessService::class)->getAllAssignableRoles();
        return view('admin.registrations.edit', compact('user', 'assignableRoles'));
    }

    private function requireApplicant(User $user): void
    {
        abort_unless(in_array($user->role, self::APPLICANT_ROLES, true), 404);
    }

    private function documentPath(User $user): string
    {
        $this->requireApplicant($user);
        $field = request()->query('side') === 'back' ? 'nid_back_file' : 'nid_file';
        $stored = $user->reg_data[$field] ?? null;
        abort_unless(is_string($stored) && $stored !== '', 404);
        if (PrivateDocs::isPrivate($stored)) {
            return $stored;
        }

        return DB::transaction(function () use ($user, $field) {
            $locked = User::lockForUpdate()->findOrFail($user->id);
            $this->requireApplicant($locked);
            $reg = $locked->reg_data;
            $stored = PrivateDocs::secure($reg[$field] ?? null);
            abort_unless(PrivateDocs::isPrivate($stored), 404);
            $reg[$field] = $stored;
            $locked->forceFill(['reg_data' => $reg])->saveQuietly();
            return $stored;
        });
    }

    private function logAccess(User $user, string $event): void
    {
        SecurityAuditService::log($event, ['staff_id' => auth()->id(), 'applicant_id' => $user->id]);
    }

    public function printApplication(User $user)
    {
        $this->requireApplicant($user);
        $this->logAccess($user, 'REGISTRATION_PRINT_REQUEST');
        return $this->printView($user, false);
    }

    public function previewDocument(User $user)
    {
        $stored = $this->documentPath($user);
        $mime = PrivateDocs::mimeType($stored);
        $this->logAccess($user, 'REGISTRATION_DOCUMENT_PREVIEW');
        // A top-level PDF opens the browser's own multipage preview and print controls.
        return $mime === 'application/pdf' ? PrivateDocs::response($stored) : $this->printView($user, true);
    }

    private function printView(User $user, bool $document)
    {
        return response()->view('admin.registrations.print', compact('user', 'document'), 200, [
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'self'; script-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'",
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function document(User $user)
    {
        $response = PrivateDocs::response($this->documentPath($user));
        $this->logAccess($user, 'REGISTRATION_DOCUMENT_OPEN');
        return $response;
    }

    public function details(User $user)
    {
        $this->requireApplicant($user);
        $regData = is_array($user->reg_data) ? $user->reg_data : [];
        $author = $user->getAuthorRecord();

        $rawAvatar = $user->avatar ?: ($author?->avatar ?: ($regData['avatar'] ?? null));
        $avatarUrl = null;
        if (!empty($rawAvatar)) {
            $avatarUrl = str_starts_with($rawAvatar, 'http') ? $rawAvatar : asset('storage/' . ltrim($rawAvatar, '/'));
        }

        if ($author) {
            if (empty($regData['bio']) && !empty($author->bio)) {
                $regData['bio'] = $author->bio;
            }
            if (empty($regData['pen_name']) && !empty($author->name) && $author->name !== $user->name) {
                $regData['pen_name'] = $author->name;
            }
            if (empty($regData['name_bn']) && !empty($author->name_bn)) {
                $regData['name_bn'] = $author->name_bn;
            }
            if (empty($regData['website']) && !empty($author->website)) {
                $regData['website'] = $author->website;
            }
            if (empty($regData['payout_method']) && !empty($author->payout_account_type)) {
                $regData['payout_method'] = $author->payout_account_type;
            }
            if (empty($regData['payout_number']) && !empty($author->payout_account_details)) {
                $regData['payout_number'] = $author->payout_account_details;
            }
            if (!empty($author->social_links) && is_array($author->social_links)) {
                $regData['facebook'] = $regData['facebook'] ?? ($author->social_links['facebook'] ?? null);
                $regData['twitter']  = $regData['twitter'] ?? ($author->social_links['twitter'] ?? null);
                $regData['youtube']  = $regData['youtube'] ?? ($author->social_links['youtube'] ?? null);
            }
        }

        return response()->json([
            'success'               => true,
            'user'                  => [
                'id'                => $user->id,
                'name'              => $user->name,
                'email'             => $user->email,
                'phone'             => $user->phone,
                'role'              => $user->role,
                'reg_type'          => $user->reg_type ?? $user->role,
                'reg_status'        => $user->reg_status,
                'is_active'         => (bool) $user->is_active,
                'rejection_reason'  => $user->rejection_reason,
            ],
            'avatar_url'            => $avatarUrl,
            'summary_html'          => view('admin.registrations.summary', ['user' => $user, 'fields' => $regData])->render(),
            'actions_html'          => view('admin.registrations.print-actions', compact('user'))->render(),
            'author'                => $author ? [
                'id'            => $author->id,
                'name'          => $author->name,
                'name_bn'       => $author->name_bn,
                'slug'          => $author->slug,
                'bio'           => $author->bio,
                'is_active'     => $author->is_active,
                'is_verified'   => $author->is_verified,
            ] : null,
            'author_slug'           => $author?->slug,
            'author_id'             => $author?->id,
            'created_at_formatted'  => $user->created_at ? $user->created_at->format('d M Y, h:i A') : '',
            'approved_at_formatted' => $user->approved_at ? \Carbon\Carbon::parse($user->approved_at)->format('d M Y, h:i A') : null,
        ]);
    }

    // Update registration detail
    public function update(Request $request, User $user)
    {
        \App\Support\SellerProfile::latinYear($request);
        $validated = $request->validate([
            'name'           => ['required', 'string', 'max:255'],
            'name_bn'        => ['nullable', 'string', 'max:255'],
            'email'          => ['required', 'email', 'max:255', 'unique:users,email,' . $user->id],
            'phone'          => ['required', 'string', 'max:30', 'unique:users,phone,' . $user->id],
            'role'           => ['required', 'in:author,seller,publisher,buyer'],
            'reg_status'     => ['required', 'in:pending,approved,rejected'],
            'is_active'      => ['nullable', 'boolean'],
            'full_name'      => ['nullable', 'string', 'max:255'],
            'pen_name'       => ['nullable', 'string', 'max:255'],
            'genre'          => ['nullable', 'string', 'max:255'],
            'bio'            => ['nullable', 'string'],
            'nid'            => ['nullable', 'string', 'max:50'],
            'nid_file'       => ['nullable', 'file', 'mimes:jpeg,png,jpg,webp,pdf', 'max:10240'],
            'shop_name'      => ['nullable', 'string', 'max:255'],
            'zone'           => ['nullable', 'string', 'max:255'],
            'publisher_name' => ['nullable', 'string', 'max:255'],
            'address'        => ['nullable', 'string'],
            'trade_license'  => ['nullable', 'string', 'max:100'],
            'website'        => ['nullable', 'string', 'max:255'],
            'facebook'       => ['nullable', 'string', 'max:255'],
            'twitter'        => ['nullable', 'string', 'max:255'],
            'youtube'        => ['nullable', 'string', 'max:255'],
            'avatar'         => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp,heic,heif', 'max:20480'],
            'avatar_cropped' => ['nullable', 'string'],
        ]);

        $regData = is_array($user->reg_data) ? $user->reg_data : [];

        // 1. Process Cropped Base64 Avatar or Direct File Upload
        $avatarPath = null;
        if ($request->filled('avatar_cropped') && str_starts_with($request->input('avatar_cropped'), 'data:image')) {
            try {
                $avatarPath = \App\Services\ImageOptimizerService::convertBase64AndStore(
                    $request->input('avatar_cropped'),
                    'authors',
                    'public',
                    85,
                    600,
                    600
                );
            } catch (\Throwable $e) {
                Log::warning("Base64 avatar conversion failed: " . $e->getMessage());
            }
        }

        if (!$avatarPath && $request->hasFile('avatar')) {
            try {
                $avatarPath = \App\Services\ImageOptimizerService::convertAndStore(
                    $request->file('avatar'),
                    'authors',
                    'public',
                    85,
                    600,
                    600
                );
            } catch (\Throwable $e) {
                Log::warning("Direct avatar conversion failed: " . $e->getMessage());
            }
        }

        if ($avatarPath) {
            $user->avatar = $avatarPath;
            $regData['avatar'] = $avatarPath;
        }

        // Seller details (the same list the KYC page asks for)
        if ($validated['role'] === 'seller') {
            $regData = \App\Support\SellerProfile::apply($regData, $request->validate(\App\Support\SellerProfile::rules()));
        }

        if ($validated['role'] === 'seller') {
            $regData = \App\Support\SellerProfile::storeFiles($request, $regData);
        }

        // Process NID File upload if present
        if ($request->hasFile('nid_file')) {
            try {
                $nidPath = \App\Support\PrivateDocs::store($request->file('nid_file'));
                $regData['nid_file'] = $nidPath;
            } catch (\Throwable $e) {
                report($e);
                throw \Illuminate\Validation\ValidationException::withMessages(['nid_file' => 'পরিচয়পত্র সংরক্ষণ করা যায়নি। আবার চেষ্টা করুন।']);
            }
        }

        // Update extra reg_data fields (Author Bengali/English names, pen name, genres, bio, nid, addresses, etc.)
        $extraFields = [
            'full_name', 'name_bn', 'name_en', 'name_bangla', 'name_english',
            'pen_name', 'genre', 'genres', 'bio', 'nid', 'dob', 'profession',
            'payout_number', 'present_address', 'permanent_address', 'father_name', 'mother_name',
            'shop_name', 'zone', 'publisher_name', 'address', 'trade_license',
            'website', 'facebook', 'twitter', 'youtube'
        ];

        // for sellers these were handled above, including dropping a representative's business details
        if ($validated['role'] === 'seller') {
            $extraFields = array_diff($extraFields, array_keys(\App\Support\SellerProfile::FIELDS));
        }

        foreach ($extraFields as $field) {
            if ($request->has($field)) {
                $val = $request->input($field);
                if ($field === 'genre' && is_string($val)) {
                    $regData['genre'] = $val;
                    $regData['genres'] = array_filter(array_map('trim', explode(',', $val)));
                } else {
                    $regData[$field] = $val;
                }
            }
        }

        $wasPending = ($user->reg_status === 'pending');
        $isNowApproved = ($validated['reg_status'] === 'approved');

        // Author Name (English) is primary display name
        $user->name = trim($validated['name']);
        $user->email = $validated['email'];
        $user->phone = $validated['phone'];
        // An applicant still waiting stays a signed-in customer (role changes on approval).
        $waiting = $validated['reg_status'] === 'pending' && in_array($user->role, ['customer', 'buyer'], true)
            && in_array($validated['role'], ['author', 'publisher', 'seller'], true);
        $user->role = $waiting ? $user->role : $validated['role'];
        $user->reg_type = $validated['role'];
        $user->reg_status = $validated['reg_status'];
        $user->reg_data = $regData;
        
        // Ensure user is only active if approved or explicitly checked when approved
        // Editing a waiting applicant's details must not lock them out of their own profile.
        if (!$waiting) {
            $user->is_active = ($validated['reg_status'] === 'approved') ? $request->boolean('is_active', true) : false;
        }

        if ($wasPending && $isNowApproved) {
            $user->approved_by = auth()->id();
            $user->approved_at = now();
            $user->rejection_reason = null;
        }

        $user->save();

        // Update authors directory & linked blog posts if role is author
        if ($user->role === 'author' || $user->reg_type === 'author') {
            try {
                $authorName = !empty($regData['pen_name']) ? trim($regData['pen_name']) : (!empty($regData['name_bn']) ? trim($regData['name_bn']) : $user->name);
                $nameBn = !empty($regData['name_bn']) ? trim($regData['name_bn']) : (!empty($regData['name_bangla']) ? trim($regData['name_bangla']) : $authorName);
                $nameEn = $user->name;
                $authorAvatar = $user->avatar ?: ($avatarPath ?: ($regData['avatar'] ?? null));

                $socialLinks = array_filter([
                    'facebook' => $request->input('facebook') ?: ($regData['facebook'] ?? null),
                    'twitter'  => $request->input('twitter') ?: ($regData['twitter'] ?? null),
                    'youtube'  => $request->input('youtube') ?: ($regData['youtube'] ?? null),
                ]);

                $authorRecord = $user->getAuthorRecord();
                if ($authorRecord) {
                    if ($authorAvatar) {
                        $authorRecord->avatar = $authorAvatar;
                    }
                    $authorRecord->name = $authorName;
                    $authorRecord->name_bn = $nameBn;
                    $authorRecord->name_en = $nameEn;
                    $authorRecord->user_id = $user->id;
                    $authorRecord->email = $user->email;
                    $authorRecord->phone = $user->phone;
                    if (isset($regData['bio'])) {
                        $authorRecord->bio = $regData['bio'];
                    }
                    if (isset($regData['website'])) {
                        $authorRecord->website = $regData['website'];
                    }
                    if (!empty($socialLinks)) {
                        $authorRecord->social_links = $socialLinks;
                    }
                    $authorRecord->is_active = $user->is_active;
                    $authorRecord->is_verified = ($user->reg_status === 'approved');
                    $authorRecord->save();
                } else {
                    \Modules\Author\Models\Author::findOrCreateUnified([
                        'name'         => $authorName,
                        'name_en'      => $nameEn,
                        'name_bn'      => $nameBn,
                        'email'        => $user->email,
                        'phone'        => $user->phone,
                        'bio'          => $regData['bio'] ?? null,
                        'avatar'       => $authorAvatar,
                        'website'      => $regData['website'] ?? null,
                        'social_links' => !empty($socialLinks) ? $socialLinks : null,
                        'user_id'      => $user->id,
                        'is_active'    => $user->is_active,
                        'is_verified'  => ($user->reg_status === 'approved'),
                    ]);
                }

                // Clear author caches
                try {
                    \Illuminate\Support\Facades\Cache::forget('authors_directory_all');
                    \Illuminate\Support\Facades\Cache::forget('featured_authors_home');
                } catch (\Throwable $e) { \Illuminate\Support\Facades\Log::warning(__METHOD__ . ' suppressed error', ['error' => $e->getMessage()]); }

                // Sync blog posts owner_name
                \Modules\Blog\Models\BlogPost::where('author_id', $user->id)
                    ->orWhere('submitted_by', $user->id)
                    ->update(['owner_name' => $authorName]);
            } catch (\Throwable $e) {
                Log::warning("Could not sync updated author directory: " . $e->getMessage());
            }
        }

        // Send approval email if newly approved
        if ($wasPending && $isNowApproved && $user->email && !str_ends_with($user->email, '@buyer.ideaabd.com')) {
            try {
                Mail::to($user->email)->send(new UserApprovedMail($user));
            } catch (\Throwable $e) {
                Log::warning("Could not send user approval email on edit: " . $e->getMessage());
            }
        }

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'রেজিস্ট্রেশনের তথ্য সফলভাবে আপডেট করা হয়েছে।',
                'user'    => $user,
            ]);
        }

        return redirect()->route('admin.registrations.show', $user)
            ->with('success', 'রেজিস্ট্রেশনের তথ্য সফলভাবে আপডেট করা হয়েছে।');
    }

    // Quick Update via AJAX modal
    public function quickUpdate(Request $request, User $user)
    {
        return $this->update($request, $user);
    }

    /** The status menu on a seller's row: pending, approved or rejected. */
    public function changeStatus(Request $request, User $user)
    {
        abort_unless($user->role === User::ROLE_SELLER || $user->reg_type === 'seller', 404);
        $this->requireApplicant($user);
        $status = $request->validate(['status' => 'required|in:pending,preliminary,approved,rejected'])['status'];
        abort_if($status === 'preliminary' && !\App\Support\Appointment::appliesTo($user), 404);

        if ($status === User::STATUS_APPROVED) {
            return $this->approve($request, $user);
        }
        if ($status === User::STATUS_REJECTED) {
            return $this->reject($request, $user);
        }

        // waiting applicants sign in as customers; the seller portal opens only on approval
        $user->update([
            'role'             => 'customer',
            'reg_type'         => 'seller',
            'reg_status'       => User::STATUS_PENDING,
            'approved_by'      => null,
            'approved_at'      => null,
            'rejection_reason' => null,
            'is_active'        => true,
        ]);
        // preliminary approval opens the appointment letter to the candidate and nothing else; plain pending closes it
        $preliminary = $status === 'preliminary';
        if ($preliminary) {
            $letter = \App\Models\AppointmentLetter::firstOrNew(['user_id' => $user->id]);
            if (!$letter->exists) {
                $letter->fill(['data' => \App\Support\Appointment::dataFor($user), 'updated_by' => auth()->id()]);
            }
            $letter->released_at = now();
            $letter->save();
        } else {
            \App\Models\AppointmentLetter::where('user_id', $user->id)->update(['released_at' => null]);
        }
        $user->unsetRelation('appointmentLetter');
        SecurityAuditService::log($preliminary ? 'SELLER_PRELIMINARY_APPROVAL' : 'SELLER_STATUS_PENDING', ['staff_id' => auth()->id(), 'seller_id' => $user->id]);
        $message = $preliminary
            ? "{$user->name} — প্রাথমিক অনুমোদন দেওয়া হলো। প্রার্থী এখন নিয়োগ শর্তাবলি দেখে স্বাক্ষর করতে পারবেন।"
            : "{$user->name} — আবার অপেক্ষমাণ (Pending) করা হয়েছে।";

        return $request->wantsJson()
            ? response()->json(['success' => true, 'message' => $message] + $this->rowState($user))
            : back()->with('success', $message);
    }

    /** What the list needs to redraw one row. */
    private function rowState(User $user): array
    {
        return [
            'reg_status'  => $user->reg_status,
            'is_active'   => (bool) $user->is_active,
            'role_label'  => $user->role === 'customer' ? 'Customer' : ucfirst($user->role),
            'status_html' => view('admin.registrations.status-control', compact('user'))->render(),
            'actions_html' => view('admin.registrations.row-actions', compact('user'))->render(),
        ];
    }

    // Approve Registration
    public function approve(Request $request, User $user)
    {
        $targetRole = in_array($user->reg_type, ['author', 'publisher', 'seller', 'buyer', 'customer']) ? $user->reg_type : $user->role;
        if ($targetRole === 'buyer') {
            $targetRole = 'customer';
        }

        $user->update([
            'role'             => $targetRole,
            'reg_status'       => User::STATUS_APPROVED,
            'is_active'        => true,
            'approved_by'      => auth()->id(),
            'approved_at'      => now(),
            'rejection_reason' => null,
            'email_verified_at'=> $user->email_verified_at ?: now(),
        ]);

        // If user is author, activate & sync their entry in authors table using unified resolution
        if ($user->role === 'author' || $user->reg_type === 'author') {
            try {
                $regData = is_array($user->reg_data) ? $user->reg_data : [];
                $authorName = !empty($regData['pen_name']) ? trim($regData['pen_name']) : (!empty($regData['name_bn']) ? trim($regData['name_bn']) : $user->name);
                $nameBn = !empty($regData['name_bn']) ? trim($regData['name_bn']) : (!empty($regData['name_bangla']) ? trim($regData['name_bangla']) : $authorName);
                $nameEn = $user->name;
                $authorAvatar = $user->avatar ?: ($regData['avatar'] ?? null);

                $socialLinks = array_filter([
                    'facebook' => $regData['facebook'] ?? null,
                    'twitter'  => $regData['twitter'] ?? null,
                    'youtube'  => $regData['youtube'] ?? null,
                ]);

                $authorRecord = $user->getAuthorRecord();
                if ($authorRecord) {
                    $authorRecord->name = $authorName;
                    $authorRecord->name_bn = $nameBn;
                    $authorRecord->name_en = $nameEn;
                    $authorRecord->user_id = $user->id;
                    if (!empty($regData['bio'])) {
                        $authorRecord->bio = $regData['bio'];
                    }
                    if (!empty($authorAvatar)) {
                        $authorRecord->avatar = $authorAvatar;
                    }
                    if (!empty($regData['website'])) {
                        $authorRecord->website = $regData['website'];
                    }
                    if (!empty($socialLinks)) {
                        $authorRecord->social_links = $socialLinks;
                    }
                    $authorRecord->is_active = true;
                    $authorRecord->is_verified = true;
                    $authorRecord->save();
                } else {
                    \Modules\Author\Models\Author::findOrCreateUnified([
                        'name'         => $authorName,
                        'name_en'      => $nameEn,
                        'name_bn'      => $nameBn,
                        'email'        => $user->email,
                        'phone'        => $user->phone,
                        'bio'          => $regData['bio'] ?? null,
                        'avatar'       => $authorAvatar,
                        'website'      => $regData['website'] ?? null,
                        'social_links' => !empty($socialLinks) ? $socialLinks : null,
                        'user_id'      => $user->id,
                        'is_active'    => true,
                        'is_verified'  => true,
                    ]);
                }

                // Clear author caches
                try {
                    \Illuminate\Support\Facades\Cache::forget('authors_directory_all');
                    \Illuminate\Support\Facades\Cache::forget('featured_authors_home');
                } catch (\Throwable $e) { \Illuminate\Support\Facades\Log::warning(__METHOD__ . ' suppressed error', ['error' => $e->getMessage()]); }

                // Sync blog posts owner_name
                \Modules\Blog\Models\BlogPost::where('author_id', $user->id)
                    ->orWhere('submitted_by', $user->id)
                    ->update(['owner_name' => $authorName]);
            } catch (\Throwable $e) {
                Log::warning("Could not sync author entry on approval: " . $e->getMessage());
            }
        }

        // If user is publisher, sync/activate publisher record
        if ($user->role === 'publisher' || $user->reg_type === 'publisher') {
            try {
                $regData = is_array($user->reg_data) ? $user->reg_data : [];
                $pubName = !empty($regData['publisher_name']) ? trim($regData['publisher_name']) : (!empty($regData['company_name']) ? trim($regData['company_name']) : $user->name);
                
                $publisher = \Modules\Publisher\Models\Publisher::where('email', $user->email)
                    ->orWhere('phone', $user->phone)
                    ->orWhere('name', $pubName)
                    ->first();
                    
                if ($publisher) {
                    $publisher->update([
                        'name'         => $pubName,
                        'email'        => $user->email,
                        'phone'        => $user->phone,
                        'address'      => $regData['address'] ?? $publisher->address,
                        'country'      => $regData['country'] ?? ($publisher->country ?? 'Bangladesh'),
                        'is_active'    => true,
                        'is_verified'  => true,
                    ]);
                } else {
                    $slug = \Illuminate\Support\Str::slug($pubName) ?: 'pub-' . $user->id;
                    if (\Modules\Publisher\Models\Publisher::where('slug', $slug)->exists()) {
                        $slug .= '-' . $user->id;
                    }
                    \Modules\Publisher\Models\Publisher::create([
                        'name'        => $pubName,
                        'slug'        => $slug,
                        'email'       => $user->email,
                        'phone'       => $user->phone,
                        'address'     => $regData['address'] ?? null,
                        'country'     => $regData['country'] ?? 'Bangladesh',
                        'is_active'   => true,
                        'is_verified' => true,
                    ]);
                }
                \Illuminate\Support\Facades\Cache::forget('publishers_directory_all');
                \Illuminate\Support\Facades\Cache::forget('featured_publishers_home');
            } catch (\Throwable $e) {
                Log::warning("Could not sync publisher entry on approval: " . $e->getMessage());
            }
        }

        // Send approval notification email
        if ($user->email && !str_ends_with($user->email, '@buyer.ideaabd.com')) {
            try {
                Mail::to($user->email)->send(new UserApprovedMail($user));
            } catch (\Throwable $e) {
                Log::warning("Could not send user approval email: " . $e->getMessage());
            }
        }

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success'    => true,
                'message'    => "{$user->name} এর রেজিস্ট্রেশন অনুমোদন করা হয়েছে এবং অ্যাকাউন্টটি সক্রিয় করা হয়েছে।",
                'user'       => $user,
            ] + $this->rowState($user));
        }

        return redirect()->route('admin.registrations.index')
            ->with('success', "{$user->name} এর রেজিস্ট্রেশন অনুমোদন করা হয়েছে এবং অ্যাকাউন্টটি সক্রিয় করা হয়েছে।");
    }

    /** Directory entries of this person. A missing phone or email must not match every entry that has none. */
    private function directoryRows(string $table, User $user): \Illuminate\Database\Query\Builder
    {
        $keys = array_filter(['email' => $user->email, 'phone' => $user->phone]);

        return DB::table($table)->where(function ($q) use ($keys) {
            $keys ?: $q->whereRaw('1 = 0');
            foreach ($keys as $column => $value) {
                $q->orWhere($column, $value);
            }
        });
    }

    // Reject Registration
    public function reject(Request $request, User $user)
    {
        $request->validate(['reason' => 'required|string|max:500']);

        $user->update([
            'reg_status'       => User::STATUS_REJECTED,
            'is_active'        => false,
            'rejection_reason' => $request->reason,
        ]);

        // Deactivate linked directory entries
        if ($user->role === 'author' || $user->reg_type === 'author') {
            try {
                $this->directoryRows('authors', $user)->update(['is_active' => false]);
            } catch (\Throwable $e) {
                Log::warning("Could not deactivate author on reject: " . $e->getMessage());
            }
        }
        if ($user->role === 'publisher' || $user->reg_type === 'publisher') {
            try {
                $this->directoryRows('publishers', $user)->update(['is_active' => false, 'is_verified' => false]);
            } catch (\Throwable $e) {
                Log::warning("Could not deactivate publisher on reject: " . $e->getMessage());
            }
        }

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success'    => true,
                'message'    => "{$user->name} এর রেজিস্ট্রেশন বাতিল করা হয়েছে।",
                'reason'     => $request->reason,
                'user'       => $user,
            ] + $this->rowState($user));
        }

        return redirect()->route('admin.registrations.index')
            ->with('success', "{$user->name} এর রেজিস্ট্রেশন বাতিল করা হয়েছে।");
    }

    // Toggle Active/Inactive Status
    public function toggleStatus(Request $request, User $user)
    {
        $user->is_active = !$user->is_active;
        $user->save();

        if ($user->role === 'author' || $user->reg_type === 'author') {
            try {
                $this->directoryRows('authors', $user)->update(['is_active' => $user->is_active]);
            } catch (\Throwable $e) { \Illuminate\Support\Facades\Log::warning(__METHOD__ . ' suppressed error', ['error' => $e->getMessage()]); }
        }
        if ($user->role === 'publisher' || $user->reg_type === 'publisher') {
            try {
                $this->directoryRows('publishers', $user)->update(['is_active' => $user->is_active]);
            } catch (\Throwable $e) { \Illuminate\Support\Facades\Log::warning(__METHOD__ . ' suppressed error', ['error' => $e->getMessage()]); }
        }

        $statusText = $user->is_active ? 'সক্রিয়' : 'নিষ্ক্রিয়';

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success'   => true,
                'is_active' => $user->is_active,
                'message'   => "{$user->name} এর অ্যাকাউন্ট {$statusText} করা হয়েছে।",
            ]);
        }

        return back()->with('success', "{$user->name} এর অ্যাকাউন্ট {$statusText} করা হয়েছে।");
    }

    // Sync author profile directly to Authors Directory
    public function syncAuthor(Request $request, User $user)
    {
        try {
            $regData = is_array($user->reg_data) ? $user->reg_data : [];
            $authorName = $regData['pen_name'] ?? ($regData['name_bangla'] ?? ($regData['full_name'] ?? $user->name));
            $authorAvatar = $user->avatar ?: ($regData['avatar'] ?? null);

            $author = $user->getAuthorRecord();
            if (!$author) {
                $author = \Modules\Author\Models\Author::findOrCreateUnified([
                    'user_id'     => $user->id,
                    'name'        => $authorName,
                    'name_bn'     => $regData['name_bn'] ?? ($regData['name_bangla'] ?? null),
                    'name_en'     => $user->name,
                    'email'       => $user->email,
                    'phone'       => $user->phone,
                    'bio'         => $regData['bio'] ?? null,
                    'website'     => $regData['website'] ?? null,
                    'avatar'      => $authorAvatar,
                    'is_active'   => true,
                    'is_verified' => true,
                ]);
            } else {
                $author->name = $authorName;
                $author->name_en = $user->name;
                if (!empty($regData['name_bn']) || !empty($regData['name_bangla'])) {
                    $author->name_bn = $regData['name_bn'] ?? $regData['name_bangla'];
                }
                if (!empty($regData['bio'])) {
                    $author->bio = $regData['bio'];
                }
                if (!empty($authorAvatar)) {
                    $author->avatar = $authorAvatar;
                }
                if (!empty($user->email)) {
                    $author->email = $user->email;
                }
                if (!empty($user->phone)) {
                    $author->phone = $user->phone;
                }
                if (!empty($regData['website'])) {
                    $author->website = $regData['website'];
                }
                if (!empty($regData['payout_method'])) {
                    $author->payout_account_type = $regData['payout_method'];
                }
                if (!empty($regData['payout_number'])) {
                    $author->payout_account_details = $regData['payout_number'];
                }
                $author->is_active = true;
                $author->is_verified = true;
                $author->user_id = $user->id;
                $author->save();
            }

            // Mark status as synced
            $regData['profile_update_status'] = 'synced';
            $regData['last_synced_at'] = now()->toDateTimeString();
            $user->reg_data = $regData;
            $user->save();

            // Clear author cache
            try {
                \Illuminate\Support\Facades\Cache::forget('authors_directory_all');
                \Illuminate\Support\Facades\Cache::forget('featured_authors_home');
            } catch (\Throwable $e) { \Illuminate\Support\Facades\Log::warning(__METHOD__ . ' suppressed error', ['error' => $e->getMessage()]); }

            $authorUrl = route('authors.show', $author->slug ?: $author->id);

            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success'    => true,
                    'message'    => 'লেখক প্রোফাইল সফলভাবে লেখক ডিরেক্টরিতে সিঙ্ক ও লাইভ করা হয়েছে!',
                    'author'     => $author?->makeVisible(\Modules\Author\Models\Author::PRIVATE_FIELDS),
                    'author_url' => $authorUrl,
                ]);
            }

            return back()->with('success', 'লেখক প্রোফাইল সফলভাবে লেখক ডিরেক্টরিতে সিঙ্ক ও লাইভ করা হয়েছে!');
        } catch (\Throwable $e) {
            \Log::error('Author Sync Failed: ' . $e->getMessage());
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'সিঙ্ক করতে ত্রুটি হয়েছে: ' . $e->getMessage(),
                ], 500);
            }
            return back()->with('error', 'সিঙ্ক করতে ত্রুটি হয়েছে: ' . $e->getMessage());
        }
    }

    /** How this seller is paid. The administrator only: staff with account rights may look, not change. */
    public function payPlan(Request $request, User $user)
    {
        abort_unless(auth()->user()->isAdmin(), 403);
        abort_unless($user->role === User::ROLE_SELLER || $user->reg_type === 'seller', 404);

        $data = $request->validate([
            'pay_type'           => ['required', 'in:' . implode(',', array_keys(\App\Models\SellerPayPlan::PAY_TYPES))],
            'monthly_salary'     => ['nullable', 'required_unless:pay_type,commission', 'numeric', 'min:0', 'max:99999999'],
            'commission_percent' => ['nullable', 'required_unless:pay_type,salary', 'numeric', 'min:0', 'max:100'],
            'commission_base'    => ['nullable', 'in:' . implode(',', array_keys(\App\Models\SellerPayPlan::BASES))],
            'monthly_target'     => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'target_rule'        => ['nullable', 'in:' . implode(',', array_keys(\App\Models\SellerPayPlan::TARGET_RULES))],
            'target_bonus'       => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'note'               => ['nullable', 'string', 'max:500'],
            'effective_month'    => ['nullable', 'date_format:Y-m', 'before_or_equal:' . now()->format('Y-m')],
            'start_date'         => ['nullable', 'date', 'after:2000-01-01'],
            'tiers'              => ['nullable', 'array', 'max:10'],
            'tiers.*.from'       => ['nullable', 'required_with:tiers.*.percent', 'numeric', 'min:1', 'max:999999999'],
            'tiers.*.percent'    => ['nullable', 'required_with:tiers.*.from', 'numeric', 'min:0', 'max:100'],
            'category_rates'     => ['nullable', 'array', 'max:50'],
            'category_rates.*.id'      => ['nullable', 'required_with:category_rates.*.percent', 'integer', 'exists:categories,id'],
            'category_rates.*.percent' => ['nullable', 'required_with:category_rates.*.id', 'numeric', 'min:0', 'max:100'],
            'book_rates'         => ['nullable', 'array', 'max:50'],
            'book_rates.*.book'    => ['nullable', 'required_with:book_rates.*.percent', 'string', 'max:300'],
            'book_rates.*.percent' => ['nullable', 'required_with:book_rates.*.book', 'numeric', 'min:0', 'max:100'],
        ], [
            'monthly_salary.required_unless'     => 'মাসিক বেতনের পরিমাণ দিন।',
            'commission_percent.required_unless' => 'কমিশনের হার (%) দিন।',
            'required_with' => 'বিশেষ হারের দুটি ঘরই পূরণ করুন, অথবা দুটিই খালি রাখুন।',
        ]);
        $rates = $this->commissionRates($data);
        $month = $data['effective_month'] ?? now()->format('Y-m');
        if (\App\Support\SellerLedger::closed($month)) {
            return back()->withInput()->with('error', 'ওই মাসের হিসাব বন্ধ করা হয়েছে।');
        }

        $salaried = $data['pay_type'] !== 'commission';
        $commissioned = $data['pay_type'] !== 'salary';

        $user->payPlan()->updateOrCreate(['effective_month' => $month], [
            'pay_type'           => $data['pay_type'],
            'monthly_salary'     => $salaried ? (float) $data['monthly_salary'] : 0,
            'commission_percent' => $commissioned ? (float) $data['commission_percent'] : 0,
            'commission_base'    => $data['commission_base'] ?? 'collected',
            'monthly_target'     => $commissioned ? (float) ($data['monthly_target'] ?? 0) : 0,
            'target_rule'        => $data['target_rule'] ?? 'bonus',
            'target_bonus'       => $commissioned ? (float) ($data['target_bonus'] ?? 0) : 0,
            'note'               => $data['note'] ?? null,
            'updated_by'         => auth()->id(),
        ] + (\App\Support\SellerMoney::ready() ? ['rates' => $commissioned && $rates ? $rates : null, 'start_date' => $data['start_date'] ?? null] : []));
        \App\Models\SellerNotice::tell($user->id, 'আপনার বেতন/কমিশনের নিয়ম হালনাগাদ হয়েছে।', '/seller/pay');
        SecurityAuditService::log('SELLER_PAY_PLAN_SAVED', ['staff_id' => auth()->id(), 'seller_id' => $user->id]);

        return back()->with('success', "{$user->name} — বেতন/কমিশন সংরক্ষণ করা হয়েছে।");
    }

    /** The special rates of the pay plan form. @return array{tiers?: array, categories?: array, books?: array} */
    private function commissionRates(array $data): array
    {
        $out = [];
        foreach ($data['tiers'] ?? [] as $row) {
            if (isset($row['from'], $row['percent'])) {
                $out['tiers'][] = [(float) $row['from'], (float) $row['percent']];
            }
        }
        foreach ($data['category_rates'] ?? [] as $row) {
            if (isset($row['id'], $row['percent'])) {
                $out['categories'][(int) $row['id']] = (float) $row['percent'];
            }
        }
        foreach ($data['book_rates'] ?? [] as $i => $row) {
            if (isset($row['book'], $row['percent'])) {
                // the box offers "id — title"
                $id = preg_match('/^(\d+)\s*—/u', trim($row['book']), $m) ? (int) $m[1] : 0;
                if (!$id || !\Modules\Book\Models\Book::withoutGlobalScopes()->whereKey($id)->exists()) {
                    throw \Illuminate\Validation\ValidationException::withMessages(["book_rates.{$i}.book" => 'তালিকা থেকে বইটি বেছে নিন।']);
                }
                $out['books'][$id] = (float) $row['percent'];
            }
        }

        return $out;
    }

    /** Applicants waiting for approval sign in as customers; an ordinary customer account is not deleted from here. */
    private function isDeletableApplicant(User $user): bool
    {
        $unapprovedApplicant = $user->role === 'customer' && $user->reg_status !== User::STATUS_APPROVED
            && in_array($user->reg_type, ['seller', 'publisher', 'author'], true);

        return $unapprovedApplicant || in_array($user->role, ['seller', 'publisher', 'author', 'buyer'], true);
    }

    /**
     * Removes the account. When bills, orders, writings and so on hang on it, erasing the row would erase those too (or leave
     * them without a name), so the account is closed and hidden instead: no login, in no list, but the records stay.
     */
    private function deleteAccount(User $user): void
    {
        if ($this->keptRecords($user)) {
            $user->forceFill(['is_active' => false, 'session_invalidated_at' => now(), 'remember_token' => null])->save();
            $user->delete();

            return;
        }

        // If author, clean up entry in authors directory
        if ($user->role === 'author') {
            try {
                $this->directoryRows('authors', $user)->delete();
            } catch (\Throwable $e) {
                Log::warning("Could not clean up author directory on delete: " . $e->getMessage());
            }
        }

        $user->forceDelete();
    }

    /** What would be lost, or lose its owner, with this account; null when there is nothing. */
    private function keptRecords(User $user): ?string
    {
        $tables = [
            'bills' => ['seller_id', 'বিল'], 'seller_payouts' => ['user_id', 'বেতন-কমিশনের হিসাব'], 'seller_entries' => ['user_id', 'আয়-ব্যয়ের হিসাব'],
            'seller_stock_entries' => ['user_id', 'বইয়ের হিসাব'], 'seller_attendances' => ['user_id', 'হাজিরা'],
            'orders' => ['user_id', 'অর্ডার'], 'bulk_orders' => ['user_id', 'অর্ডার'], 'blog_posts' => ['author_id', 'ব্লগ লেখা'],
            'author_payout_requests' => ['user_id', 'রয়্যালটির হিসাব'], 'author_royalties' => ['user_id', 'রয়্যালটির হিসাব'],
            'author_honorariums' => ['author_user_id', 'সম্মানীর হিসাব'], 'ebooks' => ['author_user_id', 'ই-বুক'],
            'user_ebook_library' => ['user_id', 'কেনা ই-বুক'], 'user_subscriptions' => ['user_id', 'সদস্যতা'], 'affiliates' => ['user_id', 'অ্যাফিলিয়েট হিসাব'],
        ];
        foreach ($tables as $table => [$column, $label]) {
            if (\App\Support\SchemaCache::has($table) && DB::table($table)->where($column, $user->id)->exists()) {
                return $label;
            }
        }
        if (\App\Support\SchemaCache::has('appointment_letters') && DB::table('appointment_letters')->where('user_id', $user->id)->whereNotNull('consented_at')->exists()) {
            return 'নিয়োগপত্র';
        }
        // a letter signed once and changed since still holds a signature
        if (\App\Support\SchemaCache::has('appointment_letter_versions') && DB::table('appointment_letter_versions')->whereNotNull('appointment_letter_versions.consented_at')
            ->join('appointment_letters', 'appointment_letters.id', '=', 'appointment_letter_versions.appointment_letter_id')->where('appointment_letters.user_id', $user->id)->exists()) {
            return 'নিয়োগপত্র';
        }
        if ((float) $user->affiliate_balance > 0) {
            return 'পাওনা টাকা';
        }
        $profiles = $this->directoryRows('authors', $user)->pluck('id')->merge(DB::table('authors')->where('user_id', $user->id)->pluck('id'));
        foreach (['book_author' => 'বই', 'ebook_author' => 'ই-বুক'] as $table => $label) {
            if (\App\Support\SchemaCache::has($table) && DB::table($table)->whereIn('author_id', $profiles)->exists()) {
                return $label;
            }
        }

        return null;
    }

    /** Deletes several accounts of any status. Administrator only; staff accounts and one's own are never touched. */
    public function bulkDelete(Request $request)
    {
        abort_unless($request->user()?->isAdmin(), 403);
        $ids = $request->validate(['ids' => 'required|array|max:100', 'ids.*' => 'integer|distinct'])['ids'];

        $deleted = $kept = [];
        $archived = 0;
        foreach ($ids as $id) {
            DB::transaction(function () use ($id, &$deleted, &$kept, &$archived) {
                // read again under a lock: the role may have changed since the page was opened
                $user = User::lockForUpdate()->find($id);
                if (!$user) {
                    return;
                }
                if ($user->isSubAdmin() || $user->is(auth()->user())) {
                    $kept[] = "{$user->name} (অ্যাডমিন বা কর্মকর্তা)";
                    return;
                }
                $this->deleteAccount($user);
                $archived += $user->trashed() ? 1 : 0;
                $deleted[$user->id] = $user->name;
            });
        }

        if ($deleted) {
            app(\App\Services\AdminAccessService::class)->log('users_bulk_deleted',
                'একসাথে অ্যাকাউন্ট মুছেছেন: ' . collect($deleted)->map(fn ($name, $id) => "{$name} (#{$id})")->implode(', '));
        }

        $bn = fn (int $n) => \App\Support\Bn::digits($n);
        $message = $deleted ? $bn(count($deleted)) . 'টি অ্যাকাউন্ট মুছে ফেলা হয়েছে।' : 'কোনো অ্যাকাউন্ট মোছা হয়নি।';
        if ($archived) {
            $message .= ' এর মধ্যে ' . $bn($archived) . 'টির বিল, অর্ডার, বই বা লেখা আছে, সেগুলো রাখা হয়েছে।';
        }
        if ($kept) {
            $message .= ' মোছা হয়নি ' . $bn(count($kept)) . 'টি: ' . implode(', ', array_slice($kept, 0, 5)) . (count($kept) > 5 ? ' ও আরও ' . $bn(count($kept) - 5) . 'টি' : '') . '।';
        }

        return response()->json(['success' => (bool) $deleted, 'message' => $message, 'deleted' => array_keys($deleted), 'kept' => count($kept)], $deleted ? 200 : 422);
    }

    // Cancel / Delete registration entirely
    public function cancel(Request $request, User $user)
    {
        abort_unless($this->isDeletableApplicant($user), 404);
        $name = $user->name;
        $this->deleteAccount($user);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => "{$name} এর রেজিস্ট্রেশন আবেদন ও অ্যাকাউন্টটি সম্পূর্ণ মুছে ফেলা হয়েছে।",
            ]);
        }

        return redirect()->route('admin.registrations.index')
            ->with('success', "{$name} এর রেজিস্ট্রেশন আবেদন ও অ্যাকাউন্টটি সম্পূর্ণ মুছে ফেলা হয়েছে।");
    }
}
