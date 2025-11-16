<?php

namespace App\Jobs;

use App\Models\CsvUpload;
use App\Models\Product;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class ProcessCsvUpload implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $timeout = 3600;
    public $tries = 1;
    public $maxExceptions = 1;

    public function __construct(
        public CsvUpload $csvUpload
    ) {}

    public function handle(): void {
        $handle = null;
        
        try {
            $this->csvUpload->update(['status' => 'processing']);

            $filePath = Storage::path($this->csvUpload->filename);
            
            if (!file_exists($filePath)) {
                throw new \Exception('File not found: ' . $filePath);
            }

            $handle = fopen($filePath, 'r');
            if (!$handle) {
                throw new \Exception('Cannot open file');
            }

            $firstLine = fgets($handle);
            rewind($handle);
            
            $delimiter = substr_count($firstLine, "\t") > substr_count($firstLine, ",") ? "\t" : ",";
            
            $headers = fgetcsv($handle, 0, $delimiter);
            if (!$headers) {
                throw new \Exception('Invalid CSV format - no headers found');
            }

            $columnMap = $this->mapColumns($headers);
            
            $this->validateRequiredColumns($columnMap);

            $totalRows = $this->countRows($filePath);
            $this->csvUpload->update(['total_rows' => $totalRows]);

            $processedRows = 0;
            $batchSize = 1000;
            $batch = [];

            while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
                if (count($row) < count($headers)) continue;
                
                $uniqueKey = $this->cleanUtf8($row[$columnMap['UNIQUE_KEY']] ?? '');
                if (empty($uniqueKey)) continue;

                $batch[] = [
                    'unique_key' => $uniqueKey,
                    'product_title' => $this->cleanUtf8($row[$columnMap['PRODUCT_TITLE']] ?? ''),
                    'product_description' => $this->cleanUtf8($row[$columnMap['PRODUCT_DESCRIPTION']] ?? ''),
                    'style' => $this->cleanUtf8($row[$columnMap['STYLE#']] ?? ''),
                    'sanmar_mainframe_color' => $this->cleanUtf8($row[$columnMap['SANMAR_MAINFRAME_COLOR']] ?? ''),
                    'size' => $this->cleanUtf8($row[$columnMap['SIZE']] ?? ''),
                    'color_name' => $this->cleanUtf8($row[$columnMap['COLOR_NAME']] ?? ''),
                    'piece_price' => $this->parsePrice($row[$columnMap['PIECE_PRICE']] ?? '0'),
                    'created_at' => now(),
                    'updated_at' => now(),
                ];

                if (count($batch) >= $batchSize) {
                    $this->processBatch($batch);
                    $processedRows += count($batch);
                    $batch = [];
                    
                    $this->csvUpload->update(['processed_rows' => $processedRows]);
                    if ($processedRows % 10000 === 0) {
                        gc_collect_cycles();
                    }
                }
            }

            if (!empty($batch)) {
                $this->processBatch($batch);
                $processedRows += count($batch);
            }

            $this->csvUpload->update([
                'status' => 'completed',
                'processed_rows' => $processedRows
            ]);

        } catch (\Exception $e) {
            $errorMessage = $e->getMessage();
            if (strlen($errorMessage) > 5000) {
                $errorMessage = substr($errorMessage, 0, 5000) . '... (truncated)';
            }
            
            $this->csvUpload->update([
                'status' => 'failed',
                'error_message' => $errorMessage
            ]);
        } finally {
            if ($handle) {
                fclose($handle);
            }
        }
    }

    private function countRows(string $filePath): int {
        $handle = fopen($filePath, 'r');
        
        $firstLine = fgets($handle);
        $delimiter = substr_count($firstLine, "\t") > substr_count($firstLine, ",") ? "\t" : ",";
        rewind($handle);
        
        fgetcsv($handle, 0, $delimiter);
        
        $count = 0;
        $buffer = 8192;
        
        while (!feof($handle)) {
            $chunk = fread($handle, $buffer);
            $count += substr_count($chunk, "\n");
        }
        
        fclose($handle);
        return max(0, $count - 1);
    }

    private function processBatch(array $batch): void {
        DB::transaction(function () use ($batch) {
            $uniqueKeys = array_column($batch, 'unique_key');
            $existing = Product::whereIn('unique_key', $uniqueKeys)->pluck('unique_key')->toArray();
            
            $toInsert = [];
            $toUpdate = [];
            
            foreach ($batch as $data) {
                if (in_array($data['unique_key'], $existing)) {
                    $toUpdate[] = $data;
                } else {
                    $toInsert[] = $data;
                }
            }
            
            if (!empty($toInsert)) {
                Product::insert($toInsert);
            }
            
            foreach ($toUpdate as $data) {
                Product::where('unique_key', $data['unique_key'])->update($data);
            }
        });
    }

    private function cleanUtf8(?string $text): string {
        if ($text === null) return '';
        
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);
        $text = preg_replace('/[\x00-\x1F\x7F]/u', '', $text);
        $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8');
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        
        return trim($text);
    }

    private function parsePrice(?string $price): float {
        if ($price === null) return 0.0;
        
        $price = preg_replace('/[^0-9.E+-]/', '', $price);
        return (float) $price;
    }

    private function mapColumns(array $headers): array {
        $map = [];
        foreach ($headers as $index => $header) {
            $cleaned = preg_replace('/^\xEF\xBB\xBF/', '', $header);
            $cleaned = preg_replace('/[\x00-\x1F\x7F]/u', '', $cleaned);
            $cleaned = strtoupper(trim($cleaned));
            $map[$cleaned] = $index;
        }
        return $map;
    }

    private function validateRequiredColumns(array $columnMap): void {
        $required = ['UNIQUE_KEY', 'PRODUCT_TITLE', 'PRODUCT_DESCRIPTION', 'STYLE#', 'SANMAR_MAINFRAME_COLOR', 'SIZE', 'COLOR_NAME', 'PIECE_PRICE'];
        
        $missing = [];
        foreach ($required as $column) {
            if (!isset($columnMap[$column])) {
                $missing[] = $column;
            }
        }
        
        if (!empty($missing)) {
            throw new \Exception("Required columns not found: " . implode(', ', $missing));
        }
    }

    public function failed(\Throwable $exception): void {
        $errorMessage = $exception->getMessage();
        if (strlen($errorMessage) > 5000) {
            $errorMessage = substr($errorMessage, 0, 5000) . '... (truncated)';
        }
        
        $this->csvUpload->update([
            'status' => 'failed',
            'error_message' => $errorMessage
        ]);
    }
}