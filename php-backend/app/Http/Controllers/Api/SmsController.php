<?php

namespace App\Http\Controllers\Api;

use App\Jobs\SendSmsCampaign;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;

class SmsController
{
    public function deliveryReport(Request $request): JsonResponse
    {
        return response()->json(['ok' => true]);
    }

    public function campaigns(Request $request): JsonResponse
    {
        $userId = $request->attributes->get('current_user')['id'];
        $page = max(1, (int) $request->query('page', 1));
        $perPage = min(100, max(1, (int) $request->query('per_page', 20)));
        $query = DB::table('sms_campaigns')->where('manager_id', $userId);
        if ($request->query('search')) {
            $query->where('message', 'ILIKE', '%'.$request->query('search').'%');
        }
        $total = (clone $query)->count();
        $rows = $query->orderByDesc('created_at')->limit($perPage)->offset(($page - 1) * $perPage)->get();

        return response()->json(['data' => $rows, 'total' => $total, 'page' => $page, 'per_page' => $perPage]);
    }

    public function deleteCampaign(Request $request, string $campaignId): JsonResponse
    {
        DB::table('sms_campaigns')->where('id', $campaignId)->where('manager_id', $request->attributes->get('current_user')['id'])->delete();

        return response()->json(['message' => 'Campaign deleted']);
    }

    public function broadcast(Request $request): JsonResponse
    {
        $data = $request->json()->all();
        if ($data === []) {
            return response()->json(['error' => 'Request body required'], 400);
        }
        $message = trim((string) ($data['message'] ?? ''));
        if ($message === '') {
            return response()->json(['error' => 'Message is required'], 400);
        }
        $rawRecipients = $data['recipients'] ?? [];
        $rawNumbers = $data['numbers'] ?? [];
        if (! is_array($rawRecipients) || ! is_array($rawNumbers)) {
            return response()->json(['error' => 'No valid recipient numbers provided'], 400);
        }
        $candidates = $rawRecipients !== [] ? $rawRecipients : $rawNumbers;
        $recipients = [];
        foreach ($candidates as $recipient) {
            if (is_array($recipient)) {
                $phone = $this->normalizePhone((string) ($recipient['phone'] ?? ''));
                if ($phone !== null) {
                    $recipient['phone'] = $phone;
                    $recipients[$phone] = $recipient;
                }
            } else {
                $phone = $this->normalizePhone((string) $recipient);
                if ($phone !== null) {
                    $recipients[$phone] = $phone;
                }
            }
        }
        if ($recipients === []) {
            return response()->json(['error' => 'No valid recipient numbers provided'], 400);
        }
        $campaignId = (string) Str::uuid();
        $scheduledAt = $data['scheduled_at'] ?? null;
        $scheduled = $scheduledAt !== null && $scheduledAt !== '';
        $row = [
            'id' => $campaignId,
            'manager_id' => $request->attributes->get('current_user')['id'],
            'message' => $message,
            'recipient_count' => count($recipients),
            'sent_count' => 0,
            'failed_count' => 0,
            'status' => $scheduled ? 'scheduled' : 'sending',
            'recipient_numbers' => json_encode(array_values($recipients), JSON_THROW_ON_ERROR),
            'scheduled_at' => $scheduledAt,
            'created_at' => now(),
        ];
        DB::table('sms_campaigns')->insert($row);
        SendSmsCampaign::dispatch($campaignId)->delay($scheduled ? now()->parse((string) $scheduledAt) : now());
        $responseRow = $row;
        $responseRow['recipient_numbers'] = array_values($recipients);

        return response()->json(['data' => (object) $responseRow, 'invalid_numbers' => count($candidates) - count($recipients)], 201);
    }

    public function uploadNumbers(Request $request): JsonResponse
    {
        $file = $request->file('file');
        if ($file === null) {
            return response()->json(['error' => 'No file uploaded'], 400);
        }
        if ($file->getSize() > 10 * 1024 * 1024) {
            return response()->json(['error' => 'File exceeds the 10 MB import limit'], 413);
        }
        $extension = strtolower($file->getClientOriginalExtension());
        $values = [];
        try {
            if ($extension === 'csv') {
                $handle = fopen($file->getRealPath(), 'rb');
                if ($handle === false) {
                    throw new \RuntimeException('unreadable upload');
                }
                while (($cells = fgetcsv($handle)) !== false) {
                    foreach ($cells as $cell) {
                        if (trim((string) $cell) !== '') {
                            $values[] = trim((string) $cell);
                        }
                    }
                    if (count($values) > 100000) {
                        fclose($handle);

                        return response()->json(['error' => 'File exceeds the 100000-value import limit'], 413);
                    }
                }
                fclose($handle);
            } elseif (in_array($extension, ['xlsx', 'xls'], true)) {
                $reader = IOFactory::createReader($extension === 'xls' ? 'Xls' : 'Xlsx');
                $reader->setReadDataOnly(true);
                $spreadsheet = $reader->load($file->getRealPath());
                $sheet = $spreadsheet->getActiveSheet();
                if ($sheet->getHighestRow() > 100001 || $sheet->getHighestColumn() > 'ZZ') {
                    $spreadsheet->disconnectWorksheets();

                    return response()->json(['error' => 'File exceeds the 100000-value import limit'], 413);
                }
                foreach ($sheet->getRowIterator() as $row) {
                    foreach ($row->getCellIterator() as $cell) {
                        if ($cell->getValue() !== null) {
                            $values[] = trim((string) $cell->getValue());
                        }
                    }
                }
                $spreadsheet->disconnectWorksheets();
            } else {
                return response()->json(['error' => 'Only CSV and XLSX files are supported'], 400);
            }
        } catch (\Throwable) {
            return response()->json(['error' => 'Failed to parse file: invalid spreadsheet'], 422);
        }
        $numbers = [];
        $invalid = 0;
        foreach ($values as $value) {
            $phone = $this->normalizePhone($value);
            if ($phone === null || isset($numbers[$phone])) {
                $invalid++;

                continue;
            }
            $numbers[$phone] = true;
        }
        $valid = array_keys($numbers);

        return response()->json(['numbers' => $valid, 'count' => count($valid), 'invalid_count' => $invalid, 'preview' => array_slice($valid, 0, 10)]);
    }

    public function templates(Request $request): JsonResponse
    {
        return response()->json(['data' => DB::table('sms_templates')->where('manager_id', $request->attributes->get('current_user')['id'])->orderByDesc('created_at')->get()]);
    }

    public function createTemplate(Request $request): JsonResponse
    {
        $data = $request->json()->all();
        if ($data === []) {
            return response()->json(['error' => 'Request body required'], 400);
        }
        $name = trim((string) ($data['name'] ?? ''));
        $content = trim((string) ($data['content'] ?? ''));
        if ($name === '' || $content === '') {
            return response()->json(['error' => 'Name and content required'], 400);
        }
        $row = ['id' => (string) Str::uuid(), 'manager_id' => $request->attributes->get('current_user')['id'], 'name' => $name, 'content' => $content, 'created_at' => now()];
        DB::table('sms_templates')->insert($row);

        return response()->json(['data' => (object) $row], 201);
    }

    public function deleteTemplate(Request $request, string $templateId): JsonResponse
    {
        DB::table('sms_templates')->where('id', $templateId)->where('manager_id', $request->attributes->get('current_user')['id'])->delete();

        return response()->json(['message' => 'Template deleted']);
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
}
