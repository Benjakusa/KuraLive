<?php

namespace App\Http\Controllers\Api;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;

class ContactsController
{
    public function index(Request $request): JsonResponse
    {
        $managerId = (string) $request->attributes->get('current_user')['id'];
        $page = max(1, (int) $request->query('page', 1));
        $perPage = min(200, max(1, (int) $request->query('per_page', 50)));
        $query = $this->filteredContacts($request, $managerId);
        $total = (clone $query)->count();
        $rows = $query->orderByDesc('created_at')->limit($perPage)->offset(($page - 1) * $perPage)->get();

        return response()->json(['data' => $rows, 'total' => $total, 'page' => $page, 'per_page' => $perPage]);
    }

    public function groups(Request $request): JsonResponse
    {
        $managerId = (string) $request->attributes->get('current_user')['id'];
        $query = $this->filteredContacts($request, $managerId);
        $groups = $query->select('group_label')
            ->selectRaw('COUNT(*) AS contact_count, COUNT(DISTINCT county) AS county_count, COUNT(DISTINCT constituency) AS constituency_count, COUNT(DISTINCT ward) AS ward_count, COUNT(DISTINCT polling_station) AS station_count, array_agg(DISTINCT county) FILTER (WHERE county IS NOT NULL) AS counties, MAX(created_at) AS last_updated')
            ->groupBy('group_label')->orderByDesc('last_updated')->get();
        $geo = DB::table('sms_contacts')->where('manager_id', $managerId)
            ->selectRaw('array_agg(DISTINCT county ORDER BY county) FILTER (WHERE county IS NOT NULL) AS counties, array_agg(DISTINCT constituency ORDER BY constituency) FILTER (WHERE constituency IS NOT NULL) AS constituencies, array_agg(DISTINCT ward ORDER BY ward) FILTER (WHERE ward IS NOT NULL) AS wards, array_agg(DISTINCT polling_station ORDER BY polling_station) FILTER (WHERE polling_station IS NOT NULL) AS stations')
            ->first();

        return response()->json(['data' => $groups, 'geo_options' => [
            'counties' => $geo->counties ?? [],
            'constituencies' => $geo->constituencies ?? [],
            'wards' => $geo->wards ?? [],
            'stations' => $geo->stations ?? [],
        ]]);
    }

    public function groupPhones(Request $request): JsonResponse
    {
        $managerId = (string) $request->attributes->get('current_user')['id'];
        $query = DB::table('sms_contacts')->where('manager_id', $managerId);
        foreach (['group_label', 'county', 'constituency', 'ward', 'polling_station'] as $column) {
            if ($request->query($column)) {
                $query->where($column, $request->query($column));
            }
        }
        $rows = $query->limit((int) config('app.max_page_size', 200))->get(['phone', 'name', 'county', 'polling_station']);

        return response()->json(['data' => $rows, 'count' => $rows->count()]);
    }

    public function import(Request $request): JsonResponse
    {
        $file = $request->file('file');
        if ($file === null) {
            return response()->json(['error' => 'No file uploaded'], 400);
        }
        if ($file->getSize() > 10 * 1024 * 1024) {
            return response()->json(['error' => 'File exceeds the 10 MB import limit'], 413);
        }
        $extension = strtolower($file->getClientOriginalExtension());
        if (! in_array($extension, ['csv', 'xlsx', 'xls'], true)) {
            return response()->json(['error' => 'Only CSV and XLSX files are supported'], 400);
        }
        $handle = null;
        $spreadsheet = null;
        $sheet = null;
        if ($extension === 'csv') {
            $handle = fopen($file->getRealPath(), 'rb');
            if ($handle === false) {
                return response()->json(['error' => 'Failed to parse file: unreadable upload'], 422);
            }
            $header = fgetcsv($handle);
        } else {
            try {
                $reader = IOFactory::createReader($extension === 'xls' ? 'Xls' : 'Xlsx');
                $reader->setReadDataOnly(true);
                $spreadsheet = $reader->load($file->getRealPath());
                $sheet = $spreadsheet->getActiveSheet();
                if ($sheet->getHighestRow() > 100001 || $sheet->getHighestColumn() > 'ZZ') {
                    $spreadsheet->disconnectWorksheets();

                    return response()->json(['error' => 'File exceeds the 100000-row import limit'], 413);
                }
                $header = $sheet->rangeToArray('A1:'.$sheet->getHighestColumn().'1', null, true, false)[0] ?? [];
            } catch (\Throwable) {
                return response()->json(['error' => 'Failed to parse file: invalid spreadsheet'], 422);
            }
        }
        if (! is_array($header) || $header === []) {
            if (is_resource($handle)) {
                fclose($handle);
            }
            $spreadsheet?->disconnectWorksheets();

            return response()->json(['error' => 'Empty file'], 400);
        }
        $columns = array_map(static fn (mixed $value): string => str_replace(' ', '_', strtolower(trim((string) $value))), $header);
        $defaults = [
            'county' => trim((string) $request->input('county', '')),
            'constituency' => trim((string) $request->input('constituency', '')),
            'ward' => trim((string) $request->input('ward', '')),
            'polling_station' => trim((string) $request->input('polling_station', '')),
        ];
        $group = trim((string) $request->input('group_label', '')) ?: 'Imported Contacts';
        $managerId = (string) $request->attributes->get('current_user')['id'];
        $rows = [];
        $saved = 0;
        $invalid = 0;

        $rowNumber = 2;
        $importedRows = 0;
        while (true) {
            if (is_resource($handle)) {
                $cells = fgetcsv($handle);
                if ($cells === false) {
                    break;
                }
            } else {
                if ($sheet === null || $rowNumber > $sheet->getHighestRow()) {
                    break;
                }
                $cells = $sheet->rangeToArray('A'.$rowNumber.':'.$sheet->getHighestColumn().$rowNumber, null, true, false)[0] ?? [];
                $cells = array_map(static fn (mixed $value): string => $value === null ? '' : (string) $value, $cells);
                $rowNumber++;
            }
            if ($cells === [null] || $cells === []) {
                continue;
            }
            if (++$importedRows > 100000) {
                if (is_resource($handle)) {
                    fclose($handle);
                }
                $spreadsheet?->disconnectWorksheets();

                return response()->json(['error' => 'File exceeds the 100000-row import limit'], 413);
            }
            $record = [];
            foreach ($columns as $index => $column) {
                if (array_key_exists($index, $cells)) {
                    $record[$column] = $cells[$index];
                }
            }
            if ($record === []) {
                $invalid++;

                continue;
            }
            $phone = $this->normalizePhone($this->firstValue($record, ['phone', 'mobile', 'number', 'tel', 'msisdn']));
            if ($phone === null) {
                $invalid++;

                continue;
            }
            $rows[] = [
                'id' => (string) Str::uuid(),
                'manager_id' => $managerId,
                'phone' => $phone,
                'name' => $this->firstValue($record, ['name', 'full_name', 'voter_name', 'contact_name']) ?: null,
                'county' => $this->firstValue($record, ['county']) ?: ($defaults['county'] ?: null),
                'constituency' => $this->firstValue($record, ['constituency']) ?: ($defaults['constituency'] ?: null),
                'ward' => $this->firstValue($record, ['ward']) ?: ($defaults['ward'] ?: null),
                'polling_station' => $this->firstValue($record, ['polling_station', 'station', 'station_name']) ?: ($defaults['polling_station'] ?: null),
                'group_label' => $group,
                'created_at' => now(),
            ];
            if (count($rows) >= 500) {
                $saved += count($rows);
                $this->upsertContacts($rows);
                $rows = [];
            }
        }
        if (is_resource($handle)) {
            fclose($handle);
        }
        $spreadsheet?->disconnectWorksheets();
        if ($rows !== []) {
            $saved += count($rows);
            $this->upsertContacts($rows);
        }

        return response()->json(['saved' => $saved, 'skipped_invalid' => $invalid, 'skipped_duplicate' => 0, 'group_label' => $group], 201);
    }

    public function deleteGroup(Request $request): JsonResponse
    {
        $group = trim((string) $request->query('group_label', ''));
        if ($group === '') {
            return response()->json(['error' => 'group_label required'], 400);
        }
        $deleted = DB::table('sms_contacts')->where('manager_id', $request->attributes->get('current_user')['id'])->where('group_label', $group)->delete();

        return response()->json(['deleted' => $deleted]);
    }

    public function delete(Request $request, string $contactId): JsonResponse
    {
        DB::table('sms_contacts')->where('id', $contactId)->where('manager_id', $request->attributes->get('current_user')['id'])->delete();

        return response()->json(['message' => 'Contact deleted']);
    }

    private function filteredContacts(Request $request, string $managerId): Builder
    {
        $query = DB::table('sms_contacts')->where('manager_id', $managerId);
        foreach (['group_label', 'county', 'constituency', 'ward', 'polling_station'] as $column) {
            if ($request->query($column)) {
                $query->where($column, $request->query($column));
            }
        }
        if ($request->query('search')) {
            $search = '%'.$request->query('search').'%';
            $query->where(static fn ($builder) => $builder->where('name', 'ILIKE', $search)->orWhere('phone', 'ILIKE', $search));
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $record
     * @param  list<string>  $keys
     */
    private function firstValue(array $record, array $keys): string
    {
        foreach ($keys as $key) {
            if (isset($record[$key]) && trim((string) $record[$key]) !== '') {
                return trim((string) $record[$key]);
            }
        }

        return '';
    }

    private function normalizePhone(string $phone): ?string
    {
        $phone = preg_replace('/[\s\-().]/', '', trim($phone)) ?? '';
        if (preg_match('/^0[17]\d{8}$/', $phone) === 1) {
            $phone = '+254'.substr($phone, 1);
        } elseif (preg_match('/^254[17]\d{8}$/', $phone) === 1) {
            $phone = '+'.$phone;
        } elseif (preg_match('/^[17]\d{8}$/', $phone) === 1) {
            $phone = '+254'.$phone;
        }

        return preg_match('/^\+[1-9]\d{7,14}$/', $phone) === 1 ? $phone : null;
    }

    /** @param list<array<string, mixed>> $rows */
    private function upsertContacts(array $rows): void
    {
        DB::table('sms_contacts')->upsert($rows, ['manager_id', 'phone'], ['name', 'county', 'constituency', 'ward', 'polling_station', 'group_label']);
    }
}
