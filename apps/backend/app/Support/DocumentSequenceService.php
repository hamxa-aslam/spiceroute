<?php

namespace App\Support;

use App\Models\DocumentSequence;
use Illuminate\Support\Facades\DB;

class DocumentSequenceService
{
    public function next(string $documentType, string $defaultPrefix): string
    {
        return DB::transaction(function () use ($documentType, $defaultPrefix) {
            $seq = DocumentSequence::query()->where('document_type', $documentType)->lockForUpdate()->first();
            if (! $seq) {
                $seq = DocumentSequence::query()->create([
                    'document_type' => $documentType,
                    'prefix' => $defaultPrefix,
                    'next_number' => 1,
                    'padding' => 5,
                    'reset_policy' => 'never',
                ]);
                $seq = DocumentSequence::query()->where('id', $seq->id)->lockForUpdate()->first();
            }

            $number = (int) $seq->next_number;
            $seq->update(['next_number' => $number + 1]);
            $prefix = $seq->prefix ?: $defaultPrefix;
            $padding = max(1, (int) ($seq->padding ?: 5));

            return $prefix . '-' . now()->format('Ymd') . '-' . str_pad((string) $number, $padding, '0', STR_PAD_LEFT);
        });
    }
}