<?php

namespace App\Console\Commands;

use App\Consultation;
use App\MedicalRecord;
use App\Services\ClinicalAttachments;
use App\StudentComplaint;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class PrivatizeClinicalAttachments extends Command
{
    protected $signature = 'clinic:privatize-attachments {--apply : Move the files into private storage}';
    protected $description = 'Check or move legacy medical record and complaint attachments';

    public function handle(ClinicalAttachments $attachments)
    {
        $public = Storage::disk('public');
        $private = Storage::disk('local');
        $counts = ['public' => 0, 'moved' => 0, 'private' => 0, 'unresolved' => 0];

        $sources = [
            [MedicalRecord::withTrashed(), 'file'],
            [Consultation::query(), 'attachment'],
            [StudentComplaint::query(), 'attachment'],
        ];
        foreach ($sources as [$query, $column]) {
            foreach ($query->whereNotNull($column)->cursor() as $record) {
                $reference = $record->{$column};
                $path = $attachments->legacyPath($reference);
                if (!$path) {
                    if (!$attachments->isPrivateReference($reference)) {
                        $this->warn(class_basename($record).' #'.$record->id.' has an unrecognized attachment reference.');
                        $counts['unresolved']++;
                    }
                    continue;
                }

                $destination = 'legacy-clinical/'.$path;
                if (!$public->exists($path)) {
                    if ($private->exists($destination)) {
                        $counts['private']++;
                    } else {
                        $this->warn(class_basename($record).' #'.$record->id.' is missing its legacy attachment.');
                        $counts['unresolved']++;
                    }
                    continue;
                }

                $counts['public']++;
                if (!$this->option('apply')) {
                    continue;
                }

                $sourceFile = $public->path($path);
                $destinationFile = $private->path($destination);
                $private->makeDirectory(dirname($destination));
                if ($private->exists($destination) || !@rename($sourceFile, $destinationFile)) {
                    $this->warn(class_basename($record).' #'.$record->id.' could not be moved safely.');
                    $counts['unresolved']++;
                    continue;
                }

                $counts['moved']++;
            }
        }

        $this->table(array_keys($counts), [array_values($counts)]);

        return $counts['unresolved'] ? 1 : 0;
    }
}
