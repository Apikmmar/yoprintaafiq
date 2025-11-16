<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessCsvUpload;
use App\Models\CsvUpload;
use App\Http\Resources\CsvUploadResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class CsvUploadController extends Controller {
    
    public function index() {
        $uploads = CsvUpload::latest()->limit(50)->get();
        return view('csv-upload', compact('uploads'));
    }

    public function upload(Request $request) {
        try {
            $request->validate([
                'csv_file' => 'required|file|mimes:csv,txt|max:102400'
            ]);

            $file = $request->file('csv_file');
            
            $content = file_get_contents($file->getRealPath());

            if (empty($content)) {
                throw ValidationException::withMessages([
                    'csv_file' => 'File is empty'
                ]);
            }

            $firstLine = strtok($content, "\n");
            $tabCount = substr_count($firstLine, "\t");
            $commaCount = substr_count($firstLine, ",");
            
            if ($tabCount < 5 && $commaCount < 5) {
                throw ValidationException::withMessages([
                    'csv_file' => 'File must be properly delimited (comma or tab separated)'
                ]);
            }

            $filename = 'uploads/' . time() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '', $file->getClientOriginalName());
            
            if (!Storage::put($filename, $content)) {
                throw new \Exception('Failed to save uploaded file');
            }
            
            $csvUpload = CsvUpload::create([
                'filename' => $filename,
                'original_filename' => $file->getClientOriginalName(),
                'status' => 'pending'
            ]);

            ProcessCsvUpload::dispatch($csvUpload);

            return response()->json([
                'success' => true,
                'message' => 'File uploaded successfully and processing started.',
                'upload_id' => $csvUpload->id
            ]);

        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Upload failed. Please try again.'
            ], 500);
        }
    }

    public function status()
    {
        try {
            $uploads = CsvUpload::latest()->limit(50)->get();
            return CsvUploadResource::collection($uploads);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Failed to fetch status'], 500);
        }
    }
}