<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AccountApproval;
use App\Support\AccountRole;
use App\Services\SecurityAuditService;
use App\Support\PrivateDocs;
use App\Support\RegistrationColumns;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class RegistrationApprovalController extends Controller
{
    use \App\Http\Controllers\Concerns\HasControllerUtilities;

    private function approval(): AccountApproval
    {
        return app(AccountApproval::class);
    }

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
        $word = fn (string $key) => is_string($v = $request->input($key)) ? trim($v) : '';
        $status = $word('status');
        $type = $word('type');
        $query = User::with('appointmentLetter');
        $this->filterStatus($query, $status);
        $this->filterType($query, $type);
        $this->filterSearch($query, $word);
        $kind = AccountRole::key($type === '' ? 'all' : $type);   // one kind of account, with its own columns and filter
        RegistrationColumns::filter($query, $kind, $word('more'));

        $sort = $word('sort') ?: 'pending_first';
        match ($sort) {
            'latest'    => $query->latest('created_at'),
            'oldest'    => $query->oldest('created_at'),
            'name_asc'  => $query->orderBy('name', 'asc'),
            'name_desc' => $query->orderBy('name', 'desc'),
            default     => $query->orderByRaw("CASE reg_status WHEN 'pending' THEN 0 WHEN 'approved' THEN 1 ELSE 2 END")->latest('created_at'),
        };
        $query->orderByDesc('id');

        if ($word('export') === 'csv') {
            return $this->exportCsv($query, $kind);
        }

        $perPage = in_array((int) $word('per_page'), [10, 20, 25, 50, 100], true) ? (int) $word('per_page') : 20;
        $registrations = $query->paginate($perPage)->withQueryString();
        // rows left this page (approved, deleted, another filter): the last page there is, not "nothing found"
        if ($registrations->isEmpty() && $registrations->total() > 0) {
            return redirect()->to($registrations->url($registrations->lastPage()));
        }

        // The boxes count what the search, dates and the other filter leave, so they agree with the list. Everybody is in
        // exactly one group, so the groups add up to the total.
        $scope = function (bool $withStatus, bool $withType) use ($word, $status, $type, $kind) {
            $q = User::query();
            $withStatus && $this->filterStatus($q, $status);
            $this->filterType($q, $withType ? $type : '');
            $this->filterSearch($q, $word);
            $withType && RegistrationColumns::filter($q, $kind, $word('more'));

            return $q;
        };
        $byStatus = $scope(false, true)->toBase()->selectRaw('reg_status, COUNT(*) AS n')->groupBy('reg_status')->pluck('n', 'reg_status');
        $byRole = AccountRole::counts($scope(true, false));
        $counts = [
            'all'        => (int) $byStatus->sum(),
            'pending'    => (int) ($byStatus['pending'] ?? 0),
            'approved'   => (int) ($byStatus['approved'] ?? 0),
            'rejected'   => (int) ($byStatus['rejected'] ?? 0),
            'roles'      => array_sum($byRole),
            'customers'  => $byRole['buyer'],
            'authors'    => $byRole['author'],
            'publishers' => $byRole['publisher'],
            'sellers'    => $byRole['seller'],
        ];

        // the four boxes of the first page: every kind with its own numbers
        $cards = isset(AccountRole::LABELS[$kind]) ? [] : AccountRole::countsByStatus($scope(false, false));
        $cells = RegistrationColumns::values($registrations->getCollection(), $kind);
        $assignableRoles = auth()->user()->isAdmin() ? app(\App\Services\AdminAccessService::class)->getAllAssignableRoles() : [];

        return view('admin.registrations.index', compact('registrations', 'counts', 'sort', 'perPage', 'assignableRoles', 'cards', 'cells'));
    }

    private function filterStatus($query, string $status): void
    {
        match ($status) {
            '' => null,
            // "preliminary" is a pending account whose appointment letter has been opened to the candidate
            'preliminary' => $query->where('reg_status', 'pending')->whereHas('appointmentLetter', fn ($q) => $q->whereNotNull('released_at')),
            // a portal is open, but nobody is on record as having opened it
            'unrecorded' => AccountRole::whereMain($query->where('reg_status', 'approved')->whereNull('approved_by'), AccountRole::PORTAL),
            default => $query->where('reg_status', $status),
        };
    }

    private function filterType($query, string $type): void
    {
        $type = AccountRole::key($type === '' ? 'all' : $type);
        AccountRole::whereMain($query, isset(AccountRole::LABELS[$type]) && $type !== 'staff' ? $type : [...AccountRole::PORTAL, 'buyer']);
    }

    private function filterSearch($query, callable $word): void
    {
        AccountRole::search($query, $word('search'));
        foreach (['date_from' => '>=', 'date_to' => '<='] as $key => $sign) {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $word($key))) {
                $query->whereDate('created_at', $sign, $word($key));
            }
        }
    }

    /** Every row the filters match, not only the page on screen. */
    private function exportCsv($query, string $kind)
    {
        SecurityAuditService::log('REGISTRATIONS_EXPORTED', ['staff_id' => auth()->id(), 'rows' => (clone $query)->count()]);

        return response()->streamDownload(function () use ($query, $kind) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            $put = fn (array $row) => fputcsv($out, array_map(
                // a cell that starts like a formula must stay text in a spreadsheet
                fn ($v) => preg_match('/^\s*[=+@-]|^[\t\r\n]/', (string) $v) ? "'" . $v : (string) $v,
                $row
            ), ',', '"', '');
            $put(['আইডি', 'নাম', 'ভূমিকা', 'এখন যা আছেন', 'ইমেইল', 'ফোন', 'অবস্থা', 'অ্যাকাউন্ট', 'তারিখ',
                ...array_values(RegistrationColumns::COLUMNS[$kind] ?? []), ...($kind === 'buyer' ? [] : ['বাকি তথ্য'])]);
            foreach ($query->lazy(200)->chunk(200) as $people) {
            $cells = RegistrationColumns::values($people->collect()->values(), $kind);
            foreach ($people as $u) {
                $state = $u->reg_status === 'pending' && $u->appointmentLetter?->released_at ? 'preliminary' : $u->reg_status;
                $put([
                    $u->id, $u->name, AccountRole::label(AccountRole::main($u)),
                    implode(' + ', array_map(AccountRole::label(...), array_unique([AccountRole::current($u), ...AccountRole::extras($u)]))), $u->email, $u->phone,
                    ['pending' => 'অপেক্ষমাণ', 'preliminary' => 'প্রাথমিক অনুমোদিত', 'approved' => 'অনুমোদিত', 'rejected' => 'বাতিল'][$state] ?? $state,
                    $u->is_active ? 'সক্রিয়' : 'নিষ্ক্রিয়',
                    $u->created_at?->format('Y-m-d H:i'),
                    ...array_values($cells[$u->id] ?? []), ...($kind === 'buyer' ? [] : [implode(', ', RegistrationColumns::missing($u))]),
                ]);
            }
            }
            fclose($out);
        }, 'registrations_' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store, private']);
    }

    // Show individual registration detail page
    public function show(User $user)
    {
        $this->requireApplicant($user);
        return view('admin.registrations.show', compact('user'));
    }

    // Edit individual registration detail page
    public function edit(User $user)
    {
        $this->requireApplicant($user);
        return view('admin.registrations.edit', compact('user'));
    }

    /** These pages are about the public's accounts only: an administrator or a member of staff is never changed from here. */
    private function requireApplicant(User $user): void
    {
        abort_if(AccountRole::isStaff($user), 404);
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
                'reg_type'          => AccountRole::main($user),
                'role_text'         => AccountRole::label(AccountRole::main($user)) . ($user->reg_status === User::STATUS_APPROVED ? '' : ' পদের আবেদন, এখন ' . AccountRole::label(AccountRole::current($user))),
                'is_seller'         => AccountRole::main($user) === 'seller',
                'held'              => implode(', ', array_map(AccountRole::label(...), array_diff(AccountRole::granted($user), [AccountRole::main($user)]))),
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
        $this->requireApplicant($user);
        \App\Support\SellerProfile::latinYear($request);
        $validated = $request->validate([
            'name'           => ['required', 'string', 'max:255'],
            'name_bn'        => ['nullable', 'string', 'max:255'],
            'name_en'        => ['nullable', 'string', 'max:255'],
            'email'          => ['required', 'email', 'max:255', 'unique:users,email,' . $user->id],
            'phone'          => ['required', 'string', 'max:30', 'unique:users,phone,' . $user->id],
            'role'           => ['required', 'in:author,seller,publisher,buyer'],
            'reg_status'     => ['required', 'in:pending,approved,rejected'],
            'rejection_reason' => [\Illuminate\Validation\Rule::requiredIf(fn () => $request->input('reg_status') === 'rejected' && !$user->rejection_reason), 'nullable', 'string', 'max:500'],
            'keep_roles'     => ['nullable', 'boolean'],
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
        ], ['rejection_reason.required' => 'বাতিল করার কারণ লিখুন।']);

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

        $user->name = trim($validated['name']);
        $user->email = $validated['email'];
        $user->phone = $validated['phone'];
        $user->reg_data = $regData;
        $user->save();

        // The details are saved; the decision goes the same way as on the list, and only when it was changed.
        $role = $validated['role'];
        $status = $validated['reg_status'];
        $sameRole = $role === AccountRole::main($user);
        $note = null;
        if ($status === User::STATUS_APPROVED) {
            if ($sameRole && $user->reg_status === User::STATUS_APPROVED) {
                if ($user->is_active !== $request->boolean('is_active', true)) {
                    $this->approval()->setActive($user, !$user->is_active);
                }
                $role === 'author' && $this->approval()->publishAuthor($user, true);
                $role === 'publisher' && $note = $this->approval()->publishPublisher($user);
            } else {
                try {
                    $note = $this->approval()->approve($user, $role, $request->boolean('keep_roles'));
                } catch (\Illuminate\Validation\ValidationException $e) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['reg_status' => 'তথ্য সংরক্ষণ হয়েছে, তবে অনুমোদন হয়নি। ' . $e->getMessage()]);
                }
                if ($request->has('is_active') && !$request->boolean('is_active')) {
                    $this->approval()->setActive($user, false);
                }
            }
        } elseif ($status === User::STATUS_REJECTED) {
            $reason = trim((string) ($validated['rejection_reason'] ?? '')) ?: (string) $user->rejection_reason;
            if (!$sameRole) {
                $user->reg_type = $role;
                in_array($user->role, AccountRole::PORTAL, true) && $user->role = User::ROLE_CUSTOMER;
            }
            if (!$sameRole || $user->reg_status !== User::STATUS_REJECTED || $reason !== $user->rejection_reason) {
                $this->approval()->reject($user, $reason);
            }
        } elseif (!$sameRole || $user->reg_status !== User::STATUS_PENDING) {
            $this->approval()->putBack($user, $role);
        }

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'রেজিস্ট্রেশনের তথ্য সফলভাবে আপডেট করা হয়েছে।',
                'user'    => $user,
            ]);
        }

        return redirect()->route('admin.registrations.show', $user)
            ->with('success', trim('রেজিস্ট্রেশনের তথ্য সফলভাবে আপডেট করা হয়েছে। ' . $note));
    }

    // Quick Update via AJAX modal
    public function quickUpdate(Request $request, User $user)
    {
        return $this->update($request, $user);
    }

    /** The status menu on a seller's row: pending, approved or rejected. */
    public function changeStatus(Request $request, User $user)
    {
        $this->requireApplicant($user);
        abort_unless(AccountRole::main($user) === 'seller', 404);
        $status = $request->validate(['status' => 'required|in:pending,preliminary,approved,rejected'])['status'];
        abort_if($status === 'preliminary' && !\App\Support\Appointment::appliesTo($user), 404);

        if ($status === User::STATUS_APPROVED) {
            return $this->approve($request, $user);
        }
        if ($status === User::STATUS_REJECTED) {
            return $this->reject($request, $user);
        }

        $flow = app(\App\Services\AppointmentFlow::class);
        // sending opens the letter to the candidate and nothing else; plain pending closes it
        $preliminary = $status === 'preliminary';
        if ($preliminary) {
            if ($why = $flow->open($user)) {
                return $this->toLetter($request, $user, $why);
            }
        } else {
            // waiting applicants sign in as customers; the seller portal opens only on approval
            $this->approval()->putBack($user, 'seller');
            $flow->shut($user);
        }
        SecurityAuditService::log($preliminary ? 'SELLER_PRELIMINARY_APPROVAL' : 'SELLER_STATUS_PENDING', ['staff_id' => auth()->id(), 'seller_id' => $user->id]);
        $message = $preliminary
            ? "{$user->name} — নিয়োগপত্র প্রার্থীর কাছে খোলা হলো। প্রার্থী এখন পড়ে স্বাক্ষর করতে পারবেন।" . ($user->reg_status === User::STATUS_APPROVED ? ' অ্যাকাউন্ট আগের মতোই চালু আছে।' : '')
            : "{$user->name} — আবার অপেক্ষমাণ (Pending) করা হয়েছে।";

        return $request->wantsJson()
            ? response()->json(['success' => true, 'message' => $message] + $this->rowState($user))
            : back()->with('success', $message);
    }

    /** The letter is what is left to do: say so, and lead there whoever may open it. */
    private function toLetter(Request $request, User $user, string $why)
    {
        $page = auth()->user()->isAdmin() ? route('admin.registrations.appointment', $user) : null;
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['success' => false, 'message' => $why, 'redirect' => $page], 422);
        }

        return ($page ? redirect()->to($page) : back())->with('error', $why);
    }

    /** What the list needs to redraw one row. */
    private function rowState(User $user): array
    {
        return [
            'reg_status'  => $user->reg_status,
            'is_active'   => (bool) $user->is_active,
            'role_label'  => $user->role === 'customer' ? 'Customer' : ucfirst($user->role),
            'role_html'   => view('admin.registrations.role-badges', compact('user'))->render(),
            'status_html' => view('admin.registrations.status-control', compact('user'))->render(),
            'actions_html' => view('admin.registrations.row-actions', compact('user'))->render(),
        ];
    }

    // Approve Registration. keep_roles: portals the person already has stay open beside the new one.
    public function approve(Request $request, User $user)
    {
        $this->requireApplicant($user);
        try {
            $note = $this->approval()->approve($user, null, $request->boolean('keep_roles'));
        } catch (\Illuminate\Validation\ValidationException $e) {
            return $this->toLetter($request, $user, $e->getMessage());
        }
        $note = $note ? ' ' . $note : '';

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success'    => true,
                'message'    => "{$user->name} এর রেজিস্ট্রেশন অনুমোদন করা হয়েছে এবং অ্যাকাউন্টটি সক্রিয় করা হয়েছে।{$note}",
                'user'       => $user,
            ] + $this->rowState($user));
        }

        return redirect()->route('admin.registrations.index')
            ->with('success', "{$user->name} এর রেজিস্ট্রেশন অনুমোদন করা হয়েছে এবং অ্যাকাউন্টটি সক্রিয় করা হয়েছে।{$note}");
    }

    // Reject Registration
    public function reject(Request $request, User $user)
    {
        $this->requireApplicant($user);
        $request->validate(['reason' => 'required|string|max:500'], ['reason.required' => 'বাতিলের কারণ লিখুন।']);
        $this->approval()->reject($user, $request->reason);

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
        $this->requireApplicant($user);
        if (!$user->is_active && $user->reg_status === User::STATUS_REJECTED) {
            $message = 'আবেদনটি বাতিল করা আছে। আগে অপেক্ষমাণ বা অনুমোদিত করুন, তারপর অ্যাকাউন্ট চালু হবে।';

            return $request->expectsJson() ? response()->json(['success' => false, 'message' => $message], 422) : back()->with('error', $message);
        }
        $this->approval()->setActive($user, !$user->is_active);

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
        $this->requireApplicant($user);
        // only an approved author has a place in the public list
        if ($user->reg_status !== User::STATUS_APPROVED || !AccountRole::has($user, 'author')) {
            $message = 'শুধু অনুমোদিত লেখককে লেখক তালিকায় যোগ করা যায়।';

            return $request->expectsJson() ? response()->json(['success' => false, 'message' => $message], 422) : back()->with('error', $message);
        }

        try {
            $regData = is_array($user->reg_data) ? $user->reg_data : [];
            $author = $this->approval()->publishAuthor($user);

            // Mark status as synced
            $regData['profile_update_status'] = 'synced';
            $regData['last_synced_at'] = now()->toDateTimeString();
            $user->reg_data = $regData;
            $user->save();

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
                    'message' => 'সিঙ্ক করতে ত্রুটি হয়েছে: ' . \App\Support\SafeError::text($e),
                ], 500);
            }
            return back()->with('error', 'সিঙ্ক করতে ত্রুটি হয়েছে: ' . \App\Support\SafeError::text($e));
        }
    }

    /** How this seller is paid. The administrator only: staff with account rights may look, not change. */
    public function payPlan(Request $request, User $user)
    {
        abort_unless(auth()->user()->isAdmin(), 403);
        abort_unless(AccountRole::has($user, 'seller'), 404);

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
            'start_date'         => ['nullable', 'date', 'after:2000-01-01', 'required_if:salary_mode,term'],
            'end_date'           => ['nullable', 'date', 'required_if:salary_mode,term', ...($request->filled('start_date') ? ['after_or_equal:start_date'] : [])],
            'salary_mode'        => ['nullable', 'in:' . implode(',', array_keys(\App\Models\SellerPayPlan::SALARY_MODES))],
            'daily_allowance'    => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'tiers'              => ['nullable', 'array', 'max:10'],
            'tiers.*.from'       => ['nullable', 'required_with:tiers.*.percent', 'numeric', 'min:1', 'max:999999999'],
            'tiers.*.percent'    => ['nullable', 'required_with:tiers.*.from', 'numeric', 'min:0', 'max:100'],
            'category_rates'     => ['nullable', 'array', 'max:50'],
            'category_rates.*.id'      => ['nullable', 'required_with:category_rates.*.percent', 'integer', 'exists:categories,id'],
            'category_rates.*.percent' => ['nullable', 'required_with:category_rates.*.id', 'numeric', 'min:0', 'max:100'],
            'publisher_rates'    => ['nullable', 'array', 'max:50'],
            'publisher_rates.*.id'      => ['nullable', 'required_with:publisher_rates.*.percent', 'integer', 'min:0', fn ($a, $v, $fail) => (int) $v === 0 || \Illuminate\Support\Facades\DB::table('publishers')->where('id', $v)->exists() ?: $fail('তালিকা থেকে প্রকাশনী বাছুন।')],
            'publisher_rates.*.percent' => ['nullable', 'required_with:publisher_rates.*.id', 'numeric', 'min:0', 'max:100'],
            'typed_known'        => ['nullable'],
            'typed'              => ['nullable'],
            'rate_from'          => ['nullable', 'in:today,month'],
            'book_rates'         => ['nullable', 'array', 'max:50'],
            'book_rates.*.book'    => ['nullable', 'required_with:book_rates.*.percent', 'string', 'max:300'],
            'book_rates.*.percent' => ['nullable', 'required_with:book_rates.*.book', 'numeric', 'min:0', 'max:100'],
        ], [
            'monthly_salary.required_unless'     => 'সম্মানীর পরিমাণ দিন।',
            'start_date.required_if' => 'পুরো মেয়াদের সম্মানী হলে যোগদানের তারিখ লাগবে।', 'end_date.required_if' => 'পুরো মেয়াদের সম্মানী হলে শেষ তারিখ লাগবে।',
            'end_date.after_or_equal' => 'শেষ তারিখ যোগদানের আগে হতে পারে না।',
            'commission_percent.required_unless' => 'কমিশনের হার (%) দিন।',
            'required_with' => 'বিশেষ হারের দুটি ঘরই পূরণ করুন, অথবা দুটিই খালি রাখুন।',
        ]);
        $rates = $this->commissionRates($data);
        $month = $data['effective_month'] ?? now()->format('Y-m');
        if ($request->has('typed_known') && !$request->boolean('typed')) {
            $rates['typed'] = false;   // items typed in by hand bring no commission
        }
        if (\App\Support\SellerLedger::closed($month)) {
            return back()->withInput()->with('error', 'ওই মাসের হিসাব বন্ধ করা হয়েছে।');
        }

        $salaried = $data['pay_type'] !== 'commission';
        $commissioned = $data['pay_type'] !== 'salary';

        // another percent holds from today: what was sold before keeps the percent it was sold under
        $rates = $commissioned ? \App\Models\SellerPayPlan::keepingOldRate($user->id, $month, $rates, (float) $data['commission_percent'],
            $month === now()->format('Y-m') && ($data['rate_from'] ?? 'today') === 'today' ? today()->toDateString() : $month . '-01') : [];

        $terms = \App\Models\SellerPayPlan::termsReady();
        $row = \App\Models\SellerPayPlan::firstOrNew(['user_id' => $user->id, 'effective_month' => $month])->fill([
            'pay_type'           => $data['pay_type'],
            'monthly_salary'     => $salaried ? (float) $data['monthly_salary'] : 0,
            'commission_percent' => $commissioned ? (float) $data['commission_percent'] : 0,
            'commission_base'    => $data['commission_base'] ?? 'collected',
            'monthly_target'     => $commissioned ? (float) ($data['monthly_target'] ?? 0) : 0,
            'target_rule'        => $data['target_rule'] ?? 'bonus',
            'target_bonus'       => $commissioned ? (float) ($data['target_bonus'] ?? 0) : 0,
            'note'               => $data['note'] ?? null,
            'updated_by'         => auth()->id(),
        ] + (\App\Support\SellerMoney::ready() ? ['rates' => $commissioned && $rates ? $rates : null, 'start_date' => $data['start_date'] ?? null] : [])
          + ($terms ? ['end_date' => $data['end_date'] ?? null, 'salary_mode' => $salaried ? ($data['salary_mode'] ?? 'monthly') : 'monthly', 'daily_allowance' => (float) ($data['daily_allowance'] ?? 0)] : []));
        // both sides have signed other figures: only on purpose, and it stays visible
        $letter = $terms ? \App\Models\AppointmentLetter::where('user_id', $user->id)->first() : null;
        $agreed = $letter?->consented_at ? $letter->data : $letter?->inForce()?->data;
        $differs = $agreed ? \App\Support\Appointment::differences($agreed, $row) : [];
        if ($differs && !$request->boolean('differs_ok')) {
            return back()->withInput()->with('pay_differs', $differs)->with('error', 'স্বাক্ষরিত নিয়োগপত্রের সঙ্গে মিলছে না। ' . implode('; ', $differs) . '। আগে পত্র বদলে নতুন স্বাক্ষর নিন, অথবা জেনেশুনে বদলাতে চাইলে নিচের ঘরে টিক দিন।');
        }
        if ($differs && $terms) {
            $row->letter_code = null;
        }
        $row->save();
        $user->unsetRelation('payPlan');
        \App\Models\SellerNotice::tell($user->id, 'আপনার বেতন/কমিশনের নিয়ম হালনাগাদ হয়েছে।', '/seller/pay');
        SecurityAuditService::log('SELLER_PAY_PLAN_SAVED', ['staff_id' => auth()->id(), 'seller_id' => $user->id] + ($differs ? ['differs_from_letter' => $differs] : []));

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
        foreach ($data['publisher_rates'] ?? [] as $row) {
            if (isset($row['id'], $row['percent'])) {
                $out['publishers'][(int) $row['id'] === 2 ? 0 : (int) $row['id']] = (float) $row['percent'];   // 2 is the shop's own house too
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

    /**
     * Removes the account. When bills, orders, writings and so on hang on it, erasing the row would erase those too (or leave
     * them without a name), so the account is closed and hidden instead: no login, in no list, but the records stay.
     */
    private function deleteAccount(User $user): void
    {
        // a deleted publisher is not left on show in the public list; the house and its books stay on record
        if (AccountRole::has($user, 'publisher')) {
            $this->approval()->directoryRows('publishers', $user)->update(['is_active' => false, 'is_verified' => false]);
        }
        if ($this->keptRecords($user)) {
            $user->forceFill(['is_active' => false, 'session_invalidated_at' => now(), 'remember_token' => null])->save();
            $user->delete();

            return;
        }

        // If author, clean up entry in authors directory
        if (AccountRole::has($user, 'author')) {
            try {
                $this->approval()->directoryRows('authors', $user)->delete();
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
        $profiles = $this->approval()->directoryRows('authors', $user)->pluck('id')->merge(DB::table('authors')->where('user_id', $user->id)->pluck('id'));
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
                if (AccountRole::isStaff($user) || $user->is(auth()->user())) {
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
        abort_unless($request->user()?->isAdmin(), 403, 'অ্যাকাউন্ট শুধু মূল অ্যাডমিন মুছতে পারেন।');
        $this->requireApplicant($user);
        $name = $user->name;
        $this->deleteAccount($user);
        app(\App\Services\AdminAccessService::class)->log('user_deleted', "অ্যাকাউন্ট মুছেছেন: {$name} (#{$user->id})" . ($user->trashed() ? ', রেকর্ড রাখা হয়েছে' : ''));
        $message = $user->trashed()
            ? "{$name} এর অ্যাকাউন্ট বন্ধ করে তালিকা থেকে সরানো হয়েছে। বিল, অর্ডার, বই বা লেখার রেকর্ড রাখা হয়েছে।"
            : "{$name} এর আবেদন ও অ্যাকাউন্ট পুরোপুরি মুছে ফেলা হয়েছে।";

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => $message,
            ]);
        }

        return redirect()->route('admin.registrations.index')
            ->with('success', $message);
    }
}
