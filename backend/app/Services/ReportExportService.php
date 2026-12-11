<?php

namespace App\Services;

use App\Models\Task;
use App\Models\User;
use Carbon\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

class ReportExportService
{
    public function __construct(
        protected RiskEngineService $riskEngine
    ) {}

    /**
     * Kumpulkan dataset tugas terfilter & terhitung skor risikonya sesuai cakupan RBAC user.
     *
     * @return array{rows: array<int, array<int, mixed>>, summary_rows: array<int, array<int, mixed>>, scope_label: string}
     */
    public function buildDataset(User $user, array $filters = []): array
    {
        $scope = (string) ($filters['scope'] ?? 'all');
        $query = $this->riskEngine->buildScopedTaskQuery($user, $filters);

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        if (! empty($filters['deadline_filter'])) {
            $now = now();
            $h3Limit = $now->copy()->addDays(3);
            $df = strtolower(trim((string) $filters['deadline_filter']));
            if ($df === 'overdue') {
                $query->whereNotNull('deadline')->where('deadline', '<', $now)->where('status', '!=', 'approved');
            } elseif ($df === 'h3') {
                $query->whereNotNull('deadline')->where('deadline', '>=', $now)->where('deadline', '<=', $h3Limit)->where('status', '!=', 'approved');
            } elseif ($df === 'no_deadline') {
                $query->whereNull('deadline');
            }
        }

        // Ordering disesuaikan berdasarkan scope rekap yang diminta
        match ($scope) {
            'by_division' => $query->orderBy('division_id')->orderBy('deadline'),
            'by_pic' => $query->orderBy('pic_id')->orderBy('deadline'),
            'by_status' => $query->orderBy('status')->orderBy('deadline'),
            'deadline' => $query->orderByRaw('deadline IS NULL ASC')->orderBy('deadline'),
            default => $query->orderBy('event_id')->orderByRaw('deadline IS NULL ASC')->orderBy('deadline'),
        };

        $tasks = $query->with([
            'pic:id,name',
            'pics:id,name',
            'coordinator:id,name',
            'event:id,name,event_date,status,progress_percentage',
            'division:id,name',
            'checklists:id,task_id,is_done',
            'statusLogs:id,task_id,to_status,created_at',
        ])->get();

        $evaluatedMap = $this->riskEngine->evaluateTasksCollection($tasks)->keyBy('task_id');

        $rows = [];
        foreach ($tasks as $task) {
            /** @var ?array $risk */
            $risk = $evaluatedMap->get($task->id);
            $checklistTotal = (int) ($risk['checklist_total'] ?? 0);
            $checklistDone = (int) ($risk['checklist_done'] ?? 0);
            $checklistLabel = $checklistTotal > 0 ? "{$checklistDone}/{$checklistTotal}" : 'N/A';

            $rows[] = [
                'task_id' => $task->id,
                'event' => $task->event?->name ?? 'Tugas Divisi / Umum',
                'division' => $task->division?->name ?? '-',
                'title' => $task->name,
                'pic' => $risk['pic_name'] ?? 'Belum ditugaskan',
                'coordinator' => $task->coordinator?->name ?? '-',
                'priority' => strtoupper((string) ($task->priority ?? 'sedang')),
                'status' => $task->status,
                'deadline' => $task->deadline ? $task->deadline->copy()->timezone('Asia/Makassar')->format('Y-m-d H:i').' WITA' : '-',
                'checklist_progress' => $checklistLabel,
                'revision_count' => (int) ($risk['revision_count'] ?? 0),
                'risk_score' => (int) ($risk['risk_score'] ?? 0),
                'risk_level' => (string) ($risk['risk_level'] ?? 'LOW'),
                'created_at' => $task->created_at?->copy()->timezone('Asia/Makassar')->format('Y-m-d H:i').' WITA' ?: '-',
                'updated_at' => $task->updated_at?->copy()->timezone('Asia/Makassar')->format('Y-m-d H:i').' WITA' ?: '-',
                'completed_at' => $task->approved_at ? $task->approved_at->copy()->timezone('Asia/Makassar')->format('Y-m-d H:i').' WITA' : '-',
            ];
        }

        if ($scope === 'risk') {
            usort($rows, fn ($a, $b) => $b['risk_score'] <=> $a['risk_score']);
        }

        // Bangun ringkasan progres kepanitiaan / status / beban PIC untuk Sheet 2
        $summaryRows = [];
        $groupedByEvent = collect($rows)->groupBy('event');
        foreach ($groupedByEvent as $eventName => $eventTasks) {
            $total = $eventTasks->count();
            $approved = $eventTasks->where('status', 'approved')->count();
            $waitingReview = $eventTasks->where('status', 'menunggu_approval')->count();
            $stuck = $eventTasks->whereIn('status', ['stuck', 'butuh_bantuan'])->count();
            $highCrit = $eventTasks->whereIn('risk_level', ['HIGH', 'CRITICAL'])->count();
            $pct = $total > 0 ? (int) round(($approved / $total) * 100) : 0;

            $summaryRows[] = [
                $eventName,
                $total,
                $approved,
                $waitingReview,
                $stuck,
                $highCrit,
                "{$pct}%",
            ];
        }

        return [
            'rows' => $rows,
            'summary_rows' => $summaryRows,
            'scope_label' => $scope,
        ];
    }

    public function getHeaders(): array
    {
        return [
            'Task ID',
            'Event',
            'Division',
            'Judul Jobdesk',
            'PIC',
            'Coordinator',
            'Priority',
            'Status',
            'Deadline',
            'Checklist Progress',
            'Jumlah Revisi',
            'Risk Score',
            'Risk Level',
            'Created At',
            'Updated At',
            'Completed At',
        ];
    }

    /**
     * Proteksi CSV / Excel Formula Injection: prefix petik tunggal bila nilai diawali =, +, -, @, TAB, CR.
     */
    public function sanitizeCellValue(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        $str = (string) $value;
        if ($str === '' || $str === '-') {
            return $str;
        }

        if (preg_match('/^[=+\-@\t\r]/', $str)) {
            return "'".$str;
        }

        return $str;
    }

    public function streamCsvDownload(array $dataset, string $filename): StreamedResponse
    {
        $headers = $this->getHeaders();
        $rows = $dataset['rows'];

        return response()->streamDownload(function () use ($headers, $rows) {
            $out = fopen('php://output', 'wb');
            // BOM UTF-8 agar Microsoft Excel Windows membaca karakter & huruf dengan benar
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $headers);

            foreach ($rows as $row) {
                $ordered = [
                    $row['task_id'],
                    $this->sanitizeCellValue($row['event']),
                    $this->sanitizeCellValue($row['division']),
                    $this->sanitizeCellValue($row['title']),
                    $this->sanitizeCellValue($row['pic']),
                    $this->sanitizeCellValue($row['coordinator']),
                    $this->sanitizeCellValue($row['priority']),
                    $this->sanitizeCellValue($row['status']),
                    $this->sanitizeCellValue($row['deadline']),
                    $this->sanitizeCellValue($row['checklist_progress']),
                    $row['revision_count'],
                    $row['risk_score'],
                    $this->sanitizeCellValue($row['risk_level']),
                    $this->sanitizeCellValue($row['created_at']),
                    $this->sanitizeCellValue($row['updated_at']),
                    $this->sanitizeCellValue($row['completed_at']),
                ];
                fputcsv($out, $ordered);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache',
        ]);
    }

    /**
     * Buat file OOXML XLSX asli menggunakan PHP ZipArchive (tanpa library eksternal berat).
     */
    public function generateXlsxFilePath(array $dataset): string
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'bk_xlsx_');
        $xlsxPath = $tmpPath.'.xlsx';
        @unlink($tmpPath);

        $zip = new ZipArchive;
        if ($zip->open($xlsxPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Gagal membuat arsip XLSX sementara.');
        }

        $zip->addFromString('[Content_Types].xml', $this->buildContentTypesXml());
        $zip->addFromString('_rels/.rels', $this->buildRootRelsXml());
        $zip->addFromString('xl/workbook.xml', $this->buildWorkbookXml());
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->buildWorkbookRelsXml());
        $zip->addFromString('xl/styles.xml', $this->buildStylesXml());

        $detailRows = [$this->getHeaders()];
        foreach ($dataset['rows'] as $row) {
            $detailRows[] = [
                $row['task_id'],
                $row['event'],
                $row['division'],
                $row['title'],
                $row['pic'],
                $row['coordinator'],
                $row['priority'],
                $row['status'],
                $row['deadline'],
                $row['checklist_progress'],
                $row['revision_count'],
                $row['risk_score'],
                $row['risk_level'],
                $row['created_at'],
                $row['updated_at'],
                $row['completed_at'],
            ];
        }
        $zip->addFromString('xl/worksheets/sheet1.xml', $this->buildSheetXml($detailRows, [0, 10, 11]));

        $summaryHeader = [
            ['Acara / Lingkup', 'Total Tugas', 'Approved', 'Waiting Review', 'Stuck / Bantuan', 'High/Critical Risk', 'Progres'],
        ];
        $summaryRows = array_merge($summaryHeader, $dataset['summary_rows'] ?? []);
        $zip->addFromString('xl/worksheets/sheet2.xml', $this->buildSheetXml($summaryRows, [1, 2, 3, 4, 5]));

        $zip->close();

        return $xlsxPath;
    }

    private function buildSheetXml(array $rows, array $numericColIndices = []): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';

        foreach ($rows as $rIdx => $row) {
            $rowNum = $rIdx + 1;
            $xml .= "<row r=\"{$rowNum}\">";
            foreach (array_values($row) as $cIdx => $val) {
                $colRef = $this->colIndexToLetters($cIdx).$rowNum;
                $styleAttr = $rIdx === 0 ? ' s="1"' : '';

                if ($rIdx > 0 && in_array($cIdx, $numericColIndices, true) && is_numeric($val)) {
                    $numVal = (float) $val;
                    $xml .= "<c r=\"{$colRef}\" t=\"n\"{$styleAttr}><v>{$numVal}</v></c>";
                } else {
                    $safe = $this->sanitizeCellValue($val);
                    $escaped = htmlspecialchars($safe, ENT_XML1 | ENT_QUOTES, 'UTF-8');
                    $xml .= "<c r=\"{$colRef}\" t=\"inlineStr\"{$styleAttr}><is><t xml:space=\"preserve\">{$escaped}</t></is></c>";
                }
            }
            $xml .= '</row>';
        }

        $xml .= '</sheetData></worksheet>';

        return $xml;
    }

    private function colIndexToLetters(int $index): string
    {
        $letters = '';
        $n = $index + 1;
        while ($n > 0) {
            $rem = ($n - 1) % 26;
            $letters = chr(65 + $rem).$letters;
            $n = intdiv($n - 1, 26);
        }

        return $letters;
    }

    private function buildContentTypesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>';
    }

    private function buildRootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
    }

    private function buildWorkbookXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            .'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets>'
            .'<sheet name="Rekap Job Desk" sheetId="1" r:id="rId1"/>'
            .'<sheet name="Progres Kepanitiaan" sheetId="2" r:id="rId2"/>'
            .'</sheets>'
            .'</workbook>';
    }

    private function buildWorkbookRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/>'
            .'<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>';
    }

    private function buildStylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="2">'
            .'<font><sz val="11"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="11"/><name val="Calibri"/></font>'
            .'</fonts>'
            .'<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="2">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            .'</cellXfs>'
            .'</styleSheet>';
    }

    public function buildFilename(string $scope, string $format): string
    {
        $ts = Carbon::now('Asia/Makassar')->format('Ymd_His');

        return "bantukoor_rekap_{$scope}_{$ts}.{$format}";
    }
}
