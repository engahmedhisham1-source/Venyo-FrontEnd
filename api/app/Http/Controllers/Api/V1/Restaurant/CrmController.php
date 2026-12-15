<?php

namespace App\Http\Controllers\Api\V1\Restaurant;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\GuestImport;
use App\Models\Reservation;
use App\Models\RestaurantGuest;
use App\Models\SavedAudience;
use App\Services\CrmService;
use App\Services\HashidService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Release A (CRM): the restaurant's guest list, guest profile, saved audiences,
 * Add Customer and the file import.
 *
 * The diner's email address is never sent to the restaurant by any method here.
 */
class CrmController extends BaseController
{
    public function __construct(protected CrmService $crm)
    {
    }

    /* ------------------------------------------------------------------ */
    /*  Guest list (Screen 1)                                              */
    /* ------------------------------------------------------------------ */

    public function index(Request $request): JsonResponse
    {
        $restaurant = $request->user()->restaurant;
        if (!$restaurant) {
            return $this->error('Restaurant profile not found', 404);
        }

        $this->crm->reconcile($restaurant);

        $conditions = [];
        if ($request->filled('audience')) {
            $audience = $this->findAudience($restaurant->id, $request->input('audience'));
            if (!$audience) {
                return $this->error('Audience not found', 404);
            }
            $conditions = $audience->conditions ?? [];
        } else {
            $tab = (string) $request->input('tab', 'all');
            $conditions = CrmService::TABS[$tab] ?? [];
        }

        $q = $this->crm->applyConditions($this->crm->guestQuery($restaurant), $conditions, $restaurant);

        if ($request->filled('q')) {
            // Release C6: search by name, e-mail or phone. A phone is matched on its digits, so
            // "010 1234", "01012345678" and "+20 10 1234 5678" all find the same guest, whether the
            // number is on his guest card or on his Venyo account.
            $typed = trim((string) $request->input('q'));
            $term = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $typed) . '%';
            $digits = \App\Utils\Phone::searchDigits($typed);
            $q->where(function ($w) use ($term, $digits) {
                $w->where('g.name', 'like', $term)->orWhere('g.email', 'like', $term);
                if ($digits !== null) {
                    $w->orWhereRaw(
                        "REGEXP_REPLACE(COALESCE(NULLIF(g.phone, ''), (SELECT u.phone FROM users u WHERE u.id = g.user_id), ''), '[^0-9]', '') LIKE ?",
                        ['%' . $digits . '%']
                    );
                } else {
                    $w->orWhere('g.phone', 'like', $term);
                }
            });
        }

        $total = (int) (clone $q)->count();

        $sorts = ['name' => 'g.name', 'last_visit' => 'g.last_visit', 'total_visits' => 'g.total_visits', 'total_spent' => 'g.total_spent'];
        $sortKey = $sorts[$request->input('sort', 'last_visit')] ?? 'g.last_visit';
        $dir = strtolower((string) $request->input('dir', 'desc')) === 'asc' ? 'asc' : 'desc';
        if ($sortKey === 'g.last_visit') {
            $q->orderByRaw('g.last_visit IS NULL');
        }
        $q->orderBy($sortKey, $dir)->orderBy('g.id', 'desc');

        $limit = max(1, min(50, (int) $request->input('limit', 15)));
        $page = max(1, (int) $request->input('page', 1));
        $rows = $q->offset(($page - 1) * $limit)->limit($limit)->get();

        $items = $rows->map(fn($row) => $this->crm->listRow($row, $restaurant))->all();

        $paginator = new LengthAwarePaginator($items, $total, $limit, $page, ['path' => $request->url()]);

        return $this->paginate($paginator, 'Guests retrieved successfully');
    }

    public function tabCounts(Request $request): JsonResponse
    {
        $restaurant = $request->user()->restaurant;
        if (!$restaurant) {
            return $this->error('Restaurant profile not found', 404);
        }
        $this->crm->reconcile($restaurant);

        return $this->success([
            'counts'         => $this->crm->tabCounts($restaurant),
            'paused'         => $this->crm->isPaused($restaurant),
            'high_spender_amount' => (float) $restaurant->high_spender_amount,
        ]);
    }

    /* ------------------------------------------------------------------ */
    /*  Guest profile (Screen 2)                                           */
    /* ------------------------------------------------------------------ */

    public function show(Request $request, string $id, string $message = 'Operation successful', bool $reconcile = true): JsonResponse
    {
        $restaurant = $request->user()->restaurant;
        if (!$restaurant) {
            return $this->error('Restaurant profile not found', 404);
        }
        $row = $this->findGuestRow($restaurant, $id, $reconcile);
        if (!$row) {
            return $this->error('Guest not found', 404);
        }

        $visits = collect();
        $dietary = [];
        if ($row->user_id) {
            $reservations = Reservation::where('restaurant_id', $restaurant->id)
                ->where('user_id', $row->user_id)
                ->where('status', 'completed')
                ->withCount('orders')
                ->withSum('orders as preorder_total', 'total')
                ->orderByDesc('reservation_date')
                ->orderByDesc('reservation_time')
                ->get();

            $visits = $reservations->map(fn($r) => [
                'date'          => optional($r->reservation_date)->format('Y-m-d'),
                'time'          => $r->reservation_time,
                'guests_count'  => $r->guests_count,
                'occasion'      => $r->occasion,
                'has_preorder'  => ((int) $r->orders_count) > 0,
                'preorder_total' => (float) ($r->preorder_total ?? 0),
            ]);

            foreach ($reservations as $r) {
                foreach (['allergies', 'dietary_preferences'] as $field) {
                    $value = $r->{$field};
                    if (is_array($value)) {
                        $value = implode(', ', $value);
                    }
                    $value = trim((string) $value);
                    if ($value !== '' && !in_array($value, $dietary, true)) {
                        $dietary[] = $value;
                    }
                }
            }
        }

        $notes = DB::table('restaurant_guest_notes')
            ->where('restaurant_guest_id', $row->id)
            ->orderByDesc('id')
            ->get()
            ->map(fn($n) => [
                'id'         => app(HashidService::class)->encode((int) $n->id),
                'body'       => $n->body,
                'created_at' => $n->created_at,
            ]);

        $venyoPart = (float) $row->prior_spent + (float) $row->venyo_spent;

        return $this->success([
            'id'                 => app(HashidService::class)->encode((int) $row->id),
            'name'               => $row->name,
            'phone'              => $row->phone,
            'labels'             => $this->crm->labelsFor($row, $restaurant),
            'total_visits'       => (int) $row->total_visits,
            'visits_before_venyo' => (int) $row->prior_visits,
            'visits_through_venyo' => (int) $row->venyo_visits,
            'last_visit'         => $row->last_visit,
            'total_spent'        => round((float) $row->total_spent, 2),
            'spent_before_venyo_and_preorders' => round($venyoPart, 2),
            'spend_adjustment'   => round((float) $row->spend_adjustment, 2),
            'birth_day'          => $row->eff_birth_day ? (int) $row->eff_birth_day : null,
            'birth_month'        => $row->eff_birth_month ? (int) $row->eff_birth_month : null,
            'marketing'          => $this->crm->marketingText($row),
            'marketing_at'       => $row->marketing_status_at,
            'source'             => $row->source,
            'allergies_and_dietary' => $dietary,
            'visits'             => $visits,
            'notes'              => $notes,
        ], $message);
    }

    /** The manager types the Total Spent he wants; we store the difference as an adjustment. */
    public function updateSpend(Request $request, string $id): JsonResponse
    {
        $restaurant = $request->user()->restaurant;
        $row = $restaurant ? $this->findGuestRow($restaurant, $id) : null;
        if (!$row) {
            return $this->error('Guest not found', 404);
        }

        $validator = Validator::make($request->all(), [
            'total_spent' => 'required|numeric|min:0|max:100000000',
        ]);
        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $wanted = round((float) $request->input('total_spent'), 2);
        $base = (float) $row->prior_spent + (float) $row->venyo_spent;
        $adjustment = round($wanted - $base, 2);

        RestaurantGuest::where('id', $row->id)->update(['spend_adjustment' => $adjustment]);

        return $this->show($request, $id);
    }

    /**
     * Release C3 (B91, manager override): the manager types the TOTAL visits he wants for this guest,
     * to promote or demote him on the ladder (1 First-timer, 2 Returning, 3-4 Regular, 5+ VIP).
     * Visits through Venyo are real and stay; the rest is stored as visits before Venyo (prior_visits).
     * So the total can go down to the visits through Venyo, but not below them.
     */
    public function updateVisits(Request $request, string $id): JsonResponse
    {
        $restaurant = $request->user()->restaurant;
        $dbId = is_numeric($id) ? (int) $id : RestaurantGuest::decodeId($id);
        $raw = ($restaurant && $dbId)
            ? RestaurantGuest::where('restaurant_id', $restaurant->id)->where('id', $dbId)->first()
            : null;
        $rawEmail = strtolower(trim((string) ($raw->email ?? '')));
        $isUnlinkedDuplicate = $raw && empty($raw->user_id) && $rawEmail !== ''
            && RestaurantGuest::where('restaurant_id', $restaurant->id)
                ->whereNotNull('user_id')->where('id', '!=', $raw->id)
                ->where(function ($q) use ($rawEmail) {
                    $q->whereRaw('LOWER(email) = ?', [$rawEmail])
                        ->orWhereHas('user', fn($u) => $u->whereRaw('LOWER(email) = ?', [$rawEmail]));
                })->exists();
        // Release D5 (G98b): keep an unlinked duplicate row visible to the manager's edit instead of
        // letting reconcile hide it, so the safety below can protect the diner's earned status.
        $row = $raw ? ($isUnlinkedDuplicate
            ? $this->crm->guestQuery($restaurant)->where('g.id', $raw->id)->first()
            : $this->findGuestRow($restaurant, $id)) : null;
        if (!$row) {
            return $this->error('Guest not found', 404);
        }

        $validator = Validator::make($request->all(), [
            'total_visits' => 'required|integer|min:0|max:10000',
        ]);
        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $wanted = (int) $request->input('total_visits');
        $throughVenyo = (int) $row->venyo_visits;
        if ($wanted < $throughVenyo) {
            return $this->error("This guest has {$throughVenyo} completed visits through Venyo, so his total cannot be lower than {$throughVenyo}.", 422);
        }

        $old = (int) $row->prior_visits;
        $new = $wanted - $throughVenyo;

        // Release D5 (G98b): when the same diner has both a linked account row and an unlinked imported
        // row with the same email at this restaurant, lowering the unlinked row must not lower his higher
        // earned visits (his status label, deposit tier and host badge all come from visitsOfUser).
        if (empty($row->user_id)) {
            $email = strtolower(trim((string) ($row->email ?? '')));
            if ($email !== '') {
                $linked = RestaurantGuest::where('restaurant_id', $restaurant->id)
                    ->whereNotNull('user_id')
                    ->where('id', '!=', $row->id)
                    ->where(function ($q) use ($email) {
                        $q->whereRaw('LOWER(email) = ?', [$email])
                            ->orWhereHas('user', fn($u) => $u->whereRaw('LOWER(email) = ?', [$email]));
                    })
                    ->first();

                if ($linked) {
                    $linkedUserId = (int) $linked->user_id;
                    $oldEffective = $this->crm->visitsOfUser($restaurant, $linkedUserId);
                    $venyoCompleted = (int) Reservation::where('restaurant_id', $restaurant->id)
                        ->where('user_id', $linkedUserId)
                        ->where('status', 'completed')
                        ->count();
                    $otherMaxPrior = (int) RestaurantGuest::where('restaurant_id', $restaurant->id)
                        ->where('id', '!=', $row->id)
                        ->where(function ($q) use ($linkedUserId, $email) {
                            $q->where('user_id', $linkedUserId)
                                ->orWhere(fn($w) => $w->whereNull('user_id')->whereRaw('LOWER(email) = ?', [$email]));
                        })
                        ->max('prior_visits');
                    $newEffective = max($new, $otherMaxPrior) + $venyoCompleted;
                    if ($newEffective < $oldEffective) {
                        $new = max($new, $oldEffective - $venyoCompleted);
                    }
                }
            }
        }

        RestaurantGuest::where('id', $row->id)->update(['prior_visits' => $new]);

        \Illuminate\Support\Facades\Log::info('CRM_GUEST_VISITS_CHANGED', [
            'restaurant_id' => $restaurant->id,
            'guest_id' => $row->id,
            'old_prior_visits' => $old,
            'new_prior_visits' => $new,
            'by_user_id' => $request->user()->id,
        ]);

        return $this->show($request, $id, 'Visits updated', !$isUnlinkedDuplicate);
    }

    public function addNote(Request $request, string $id): JsonResponse
    {
        $restaurant = $request->user()->restaurant;
        $row = $restaurant ? $this->findGuestRow($restaurant, $id) : null;
        if (!$row) {
            return $this->error('Guest not found', 404);
        }

        $validator = Validator::make($request->all(), ['body' => 'required|string|max:2000']);
        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        DB::table('restaurant_guest_notes')->insert([
            'restaurant_guest_id' => $row->id,
            'restaurant_id'       => $restaurant->id,
            'body'                => trim($request->input('body')),
            'created_at'          => now(),
            'updated_at'          => now(),
        ]);

        return $this->show($request, $id);
    }

    public function deleteNote(Request $request, string $id, string $noteId): JsonResponse
    {
        $restaurant = $request->user()->restaurant;
        $row = $restaurant ? $this->findGuestRow($restaurant, $id) : null;
        if (!$row) {
            return $this->error('Guest not found', 404);
        }

        $noteDbId = app(HashidService::class)->decode($noteId);
        DB::table('restaurant_guest_notes')
            ->where('id', $noteDbId)
            ->where('restaurant_guest_id', $row->id)
            ->where('restaurant_id', $restaurant->id)
            ->delete();

        return $this->show($request, $id);
    }

    /* ------------------------------------------------------------------ */
    /*  Settings: the High Spender amount                                  */
    /* ------------------------------------------------------------------ */

    public function settings(Request $request): JsonResponse
    {
        $restaurant = $request->user()->restaurant;
        if (!$restaurant) {
            return $this->error('Restaurant profile not found', 404);
        }

        return $this->success([
            'high_spender_amount' => (float) $restaurant->high_spender_amount,
            'paused'              => $this->crm->isPaused($restaurant),
        ]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $restaurant = $request->user()->restaurant;
        if (!$restaurant) {
            return $this->error('Restaurant profile not found', 404);
        }

        $validator = Validator::make($request->all(), [
            'high_spender_amount' => 'required|numeric|min:0|max:100000000',
        ]);
        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $restaurant->update(['high_spender_amount' => round((float) $request->input('high_spender_amount'), 2)]);

        return $this->settings($request);
    }

    /* ------------------------------------------------------------------ */
    /*  Add Customer and import                                            */
    /* ------------------------------------------------------------------ */

    public function store(Request $request): JsonResponse
    {
        $restaurant = $request->user()->restaurant;
        if (!$restaurant) {
            return $this->error('Restaurant profile not found', 404);
        }
        if ($this->crm->isPaused($restaurant)) {
            return $this->pausedResponse();
        }
        if (!$request->boolean('consent_confirmed')) {
            return $this->error('Please tick the box confirming that these people have dealt with your restaurant.', 422);
        }

        [$clean, $error] = $this->crm->cleanRow($request->only([
            'name', 'phone', 'email', 'previous_visits', 'last_visit_date', 'total_spent', 'birthday', 'notes',
        ]));
        if ($error) {
            return $this->error($error, 422);
        }

        $import = GuestImport::create([
            'restaurant_id' => $restaurant->id,
            'kind'          => 'single',
            'rows_total'    => 1,
            'consent_text'  => CrmService::IMPORT_CONSENT_TEXT,
            'consent_at'    => now(),
        ]);

        $result = $this->crm->addGuest($restaurant, $clean, $import, 'manual');
        $import->update([
            'rows_added'   => $result === 'added' ? 1 : 0,
            'rows_skipped' => $result === 'added' ? 0 : 1,
        ]);

        if ($result === 'duplicate') {
            return $this->error('This person is already in your list (same phone or email).', 409);
        }

        return $this->success(null, 'Customer added successfully', 201);
    }

    public function importTemplate(Request $request)
    {
        $header = ['Name', 'Phone', 'Email', 'Previous Visits', 'Last Visit Date', 'Total Spent', 'Birthday', 'Notes'];
        $example = ['Karim Hassan', '01012345678', 'karim@example.com', '3', '2026-09-20', '2500', '14/03', 'Prefers the window table'];

        return response()->streamDownload(function () use ($header, $example) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // lets Excel read Arabic names correctly
            fputcsv($out, $header);
            fputcsv($out, $example);
            fclose($out);
        }, 'venyo-customers-template.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function import(Request $request): JsonResponse
    {
        $restaurant = $request->user()->restaurant;
        if (!$restaurant) {
            return $this->error('Restaurant profile not found', 404);
        }
        if ($this->crm->isPaused($restaurant)) {
            return $this->pausedResponse();
        }
        if (!$request->boolean('consent_confirmed')) {
            return $this->error('Please tick the box confirming that these people have dealt with your restaurant.', 422);
        }

        $validator = Validator::make($request->all(), [
            'file' => 'required|file|max:1024',
        ]);
        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $file = $request->file('file');
        $ext = strtolower($file->getClientOriginalExtension());
        if (!in_array($ext, ['csv', 'txt'], true)) {
            return $this->error('Please upload the CSV file. In Excel: File > Save As > CSV (Comma delimited).', 422);
        }

        $parsed = $this->readCsv($file->getRealPath());
        if (isset($parsed['error'])) {
            return $this->error($parsed['error'], 422);
        }
        $rows = $parsed['rows'];
        if (count($rows) === 0) {
            return $this->error('The file has no customer rows.', 422);
        }
        if (count($rows) > CrmService::MAX_IMPORT_ROWS) {
            return $this->error('The file has more than ' . CrmService::MAX_IMPORT_ROWS . ' rows. Please split it into smaller files.', 422);
        }

        $import = GuestImport::create([
            'restaurant_id' => $restaurant->id,
            'kind'          => 'file',
            'file_name'     => mb_substr($file->getClientOriginalName(), 0, 190),
            'rows_total'    => count($rows),
            'consent_text'  => CrmService::IMPORT_CONSENT_TEXT,
            'consent_at'    => now(),
        ]);

        $added = 0;
        $duplicates = 0;
        $errors = [];
        $seen = [];

        foreach ($rows as $lineNo => $raw) {
            [$clean, $error] = $this->crm->cleanRow($raw);
            if ($error) {
                $errors[] = ['row' => $lineNo, 'reason' => $error];
                continue;
            }
            // The same person twice inside one file.
            $key = ($clean['email'] ?? '') . '|' . ($clean['phone'] ?? '');
            if (isset($seen[$key]) || ($clean['email'] && isset($seen['e:' . $clean['email']])) || ($clean['phone'] && isset($seen['p:' . $clean['phone']]))) {
                $duplicates++;
                continue;
            }
            $seen[$key] = true;
            if ($clean['email']) {
                $seen['e:' . $clean['email']] = true;
            }
            if ($clean['phone']) {
                $seen['p:' . $clean['phone']] = true;
            }

            $result = $this->crm->addGuest($restaurant, $clean, $import, 'import');
            if ($result === 'added') {
                $added++;
            } else {
                $duplicates++;
            }
        }

        $import->update([
            'rows_added'   => $added,
            'rows_skipped' => count($rows) - $added,
        ]);

        return $this->success([
            'rows_total' => count($rows),
            'added'      => $added,
            'duplicates' => $duplicates,
            'rejected'   => count($errors),
            'errors'     => array_slice($errors, 0, 50),
        ], "Import finished: {$added} added.");
    }

    /** @return array{rows?: array<int,array>, error?: string} keyed by the line number in the file */
    protected function readCsv(string $path): array
    {
        $handle = fopen($path, 'r');
        if (!$handle) {
            return ['error' => 'The file could not be read.'];
        }

        $firstLine = fgets($handle);
        if ($firstLine === false) {
            fclose($handle);
            return ['error' => 'The file is empty.'];
        }
        $firstLine = preg_replace('/^\xEF\xBB\xBF/', '', $firstLine);
        $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';

        $header = array_map(fn($h) => $this->normalizeHeader((string) $h), str_getcsv($firstLine, $delimiter));
        $map = [
            'name' => 'name', 'phone' => 'phone', 'email' => 'email',
            'previousvisits' => 'previous_visits', 'lastvisitdate' => 'last_visit_date',
            'totalspent' => 'total_spent', 'birthday' => 'birthday', 'notes' => 'notes',
        ];
        $columns = [];
        foreach ($header as $i => $h) {
            if (isset($map[$h])) {
                $columns[$i] = $map[$h];
            }
        }
        if (!in_array('name', $columns, true)) {
            fclose($handle);
            return ['error' => 'The first row must be the column names. Please use the template (it needs at least a "Name" column).'];
        }

        $rows = [];
        $line = 1;
        while (($cells = fgetcsv($handle, 0, $delimiter)) !== false) {
            $line++;
            if ($cells === [null] || count(array_filter($cells, fn($c) => trim((string) $c) !== '')) === 0) {
                continue; // blank line
            }
            $row = [];
            foreach ($columns as $i => $key) {
                $row[$key] = $cells[$i] ?? '';
            }
            $rows[$line] = $row;
            if (count($rows) > CrmService::MAX_IMPORT_ROWS + 1) {
                break;
            }
        }
        fclose($handle);

        return ['rows' => $rows];
    }

    protected function normalizeHeader(string $h): string
    {
        $h = preg_replace('/^\xEF\xBB\xBF/', '', $h);
        return strtolower(preg_replace('/[^a-z]/i', '', $h));
    }

    protected function pausedResponse(): JsonResponse
    {
        return $this->error(
            'Importing and campaigns are paused for your restaurant while Venyo reviews your imported contacts. Please contact Venyo support.',
            423
        );
    }

    /* ------------------------------------------------------------------ */
    /*  Saved audiences (Screens 3 and 4)                                  */
    /* ------------------------------------------------------------------ */

    public function audiences(Request $request): JsonResponse
    {
        $restaurant = $request->user()->restaurant;
        if (!$restaurant) {
            return $this->error('Restaurant profile not found', 404);
        }

        $this->crm->ensureDefaultAudiences($restaurant);
        $this->crm->reconcile($restaurant);

        $list = SavedAudience::where('restaurant_id', $restaurant->id)
            ->orderBy('id')
            ->get()
            ->map(function ($a) use ($restaurant) {
                $numbers = $this->crm->audienceNumbers($restaurant, $a->conditions ?? []);
                return $this->audienceArray($a) + ['people' => $numbers['people']];
            });

        return $this->success($list);
    }

    public function previewAudience(Request $request): JsonResponse
    {
        $restaurant = $request->user()->restaurant;
        if (!$restaurant) {
            return $this->error('Restaurant profile not found', 404);
        }
        $this->crm->reconcile($restaurant);

        $conditions = $this->crm->sanitizeConditions((array) $request->input('conditions', []));

        return $this->success($this->crm->audienceNumbers($restaurant, $conditions) + ['conditions' => $conditions]);
    }

    public function showAudience(Request $request, string $id): JsonResponse
    {
        $restaurant = $request->user()->restaurant;
        $audience = $restaurant ? $this->findAudience($restaurant->id, $id) : null;
        if (!$audience) {
            return $this->error('Audience not found', 404);
        }
        $numbers = $this->crm->audienceNumbers($restaurant, $audience->conditions ?? []);

        return $this->success($this->audienceArray($audience) + $numbers);
    }

    public function storeAudience(Request $request): JsonResponse
    {
        $restaurant = $request->user()->restaurant;
        if (!$restaurant) {
            return $this->error('Restaurant profile not found', 404);
        }

        $validator = $this->audienceValidator($request);
        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $this->crm->ensureDefaultAudiences($restaurant);

        $audience = SavedAudience::create([
            'restaurant_id' => $restaurant->id,
            'name'          => trim($request->input('name')),
            'description'   => $request->filled('description') ? trim($request->input('description')) : null,
            'conditions'    => $this->crm->sanitizeConditions((array) $request->input('conditions', [])),
        ]);

        return $this->success($this->audienceArray($audience), 'Audience saved successfully', 201);
    }

    public function updateAudience(Request $request, string $id): JsonResponse
    {
        $restaurant = $request->user()->restaurant;
        $audience = $restaurant ? $this->findAudience($restaurant->id, $id) : null;
        if (!$audience) {
            return $this->error('Audience not found', 404);
        }

        $validator = $this->audienceValidator($request);
        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $audience->update([
            'name'        => trim($request->input('name')),
            'description' => $request->filled('description') ? trim($request->input('description')) : null,
            'conditions'  => $this->crm->sanitizeConditions((array) $request->input('conditions', [])),
        ]);

        return $this->success($this->audienceArray($audience), 'Audience updated successfully');
    }

    public function duplicateAudience(Request $request, string $id): JsonResponse
    {
        $restaurant = $request->user()->restaurant;
        $audience = $restaurant ? $this->findAudience($restaurant->id, $id) : null;
        if (!$audience) {
            return $this->error('Audience not found', 404);
        }

        $copy = SavedAudience::create([
            'restaurant_id' => $restaurant->id,
            'name'          => mb_substr($audience->name . ' (copy)', 0, 255),
            'description'   => $audience->description,
            'conditions'    => $audience->conditions,
        ]);

        return $this->success($this->audienceArray($copy), 'Audience duplicated successfully', 201);
    }

    public function destroyAudience(Request $request, string $id): JsonResponse
    {
        $restaurant = $request->user()->restaurant;
        $audience = $restaurant ? $this->findAudience($restaurant->id, $id) : null;
        if (!$audience) {
            return $this->error('Audience not found', 404);
        }
        $audience->delete();

        return $this->success(null, 'Audience deleted successfully');
    }

    /* ------------------------------------------------------------------ */
    /*  Helpers                                                            */
    /* ------------------------------------------------------------------ */

    protected function audienceValidator(Request $request)
    {
        return Validator::make($request->all(), [
            'name'        => 'required|string|max:120',
            'description' => 'nullable|string|max:500',
            'conditions'  => 'nullable|array',
        ]);
    }

    protected function audienceArray(SavedAudience $a): array
    {
        return [
            'id'          => $a->hashed_id,
            'name'        => $a->name,
            'description' => $a->description,
            'conditions'  => $a->conditions ?? [],
            'created_at'  => optional($a->created_at)->toIso8601String(),
        ];
    }

    protected function findAudience(int $restaurantId, string $id): ?SavedAudience
    {
        $dbId = is_numeric($id) ? (int) $id : SavedAudience::decodeId($id);
        if (!$dbId) {
            return null;
        }
        return SavedAudience::where('restaurant_id', $restaurantId)->where('id', $dbId)->first();
    }

    protected function findGuestRow($restaurant, string $id, bool $reconcile = true): ?object
    {
        $dbId = is_numeric($id) ? (int) $id : RestaurantGuest::decodeId($id);
        if (!$dbId) {
            return null;
        }
        if ($reconcile) {
            $this->crm->reconcile($restaurant);
        }

        return $this->crm->guestQuery($restaurant)->where('g.id', $dbId)->first();
    }
}
