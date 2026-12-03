<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\ItemReview;
use App\Models\PackageFile;
use App\Models\QuestionItem;
use App\Models\QuestionPackage;
use App\Enums\ItemStatus;
use Illuminate\Support\Carbon;

/**
 * Bentuk data paket/butir yang dikirim ke halaman Vue. Semua relasi yang dipakai WAJIB sudah dimuat
 * (lazy loading dimatikan di non-produksi).
 */
final class PackagePresenter
{
    /**
     * Relasi minimum untuk ringkasan paket.
     *
     * @return list<string>
     */
    public static function relations(): array
    {
        return ['subject:id,name,code', 'gradeLevel:id,name', 'assessmentPeriod.semester.year', 'teacher:id,name', 'validator:id,name'];
    }

    /**
     * @return array<string, mixed>
     */
    public static function summary(QuestionPackage $package): array
    {
        return [
            'id' => $package->id,
            'title' => $package->title,
            'status' => $package->status->value,
            'status_label' => $package->status->label(),
            'progress' => $package->progress_percent,
            'total_items' => $package->total_items,
            'approved_items' => $package->approved_items,
            'subject' => $package->subject->name,
            'subject_code' => $package->subject->code,
            'grade' => $package->gradeLevel->name,
            'period' => $package->assessmentPeriod->name,
            'teacher' => $package->teacher->name,
            'validator' => $package->validator?->name,
            'is_self_validated' => $package->is_self_validated,
            'submitted_at' => $package->submitted_at?->toIso8601String(),
            'first_reviewed_at' => $package->first_reviewed_at?->toIso8601String(),
            'fixed_at' => $package->fixed_at?->toIso8601String(),
            'locked_at' => $package->locked_at?->toIso8601String(),
            'late' => self::lateness($package),
        ];
    }

    /**
     * Keterlambatan terhadap tenggat periode. Tenggat tidak menutup unggahan; paket hanya ditandai terlambat.
     * Unggah = pengiriman paket (submitted_at) vs tenggat unggah; revisi = unggah ulang nomor (resubmitted_at) vs tenggat revisi.
     * Tenggat berlaku sampai 23:59 pada tanggalnya (zona waktu aplikasi). Relasi assessmentPeriod harus sudah dimuat.
     *
     * @return array{upload: string|null, revision: string|null, revision_items: int}
     */
    public static function lateness(QuestionPackage $package): array
    {
        $period = $package->assessmentPeriod;
        $zone = (string) config('banksoal.timezone', 'Asia/Jakarta');
        $endOf = static fn ($date): ?Carbon => $date === null ? null : Carbon::parse($date->toDateString(), $zone)->endOfDay();
        $uploadEnd = $endOf($period->upload_deadline);
        $revisionEnd = $endOf($period->revision_deadline);
        $upload = null;
        $revision = null;
        $revisionItems = 0;

        if ($uploadEnd !== null) {
            if ($package->submitted_at !== null) {
                $upload = $package->submitted_at->greaterThan($uploadEnd) ? 'terlambat' : null;
            } elseif ($package->isDraft() && now()->greaterThan($uploadEnd)) {
                $upload = 'lewat_tenggat';
            }
        }

        if ($revisionEnd !== null && $package->submitted_at !== null) {
            $revisionItems = QuestionItem::query()->where('package_id', $package->id)->where('resubmitted_at', '>', $revisionEnd)->count();

            if ($revisionItems > 0) {
                $revision = 'terlambat';
            } elseif (! $package->isLocked() && now()->greaterThan($revisionEnd)
                && QuestionItem::query()->where('package_id', $package->id)->where('status', ItemStatus::PerluGanti)->exists()) {
                $revision = 'lewat_tenggat';
            }
        }

        return ['upload' => $upload, 'revision' => $revision, 'revision_items' => $revisionItems];
    }


    /**
     * Butir lengkap (isi + riwayat). Relasi reviews.validator dan revisions harus sudah dimuat.
     *
     * @return array<string, mixed>
     */
    public static function item(QuestionItem $item, ?\Illuminate\Support\Collection $all = null): array
    {
        return [
            'passage' => self::passage($item, $all),
            'passage_prev' => self::previousPassageRange($item, $all),
            'id' => $item->id,
            'number' => $item->number,
            'status' => $item->status->value,
            'status_label' => $item->status->label(),
            'type' => $item->type->value,
            'type_label' => $item->type->label(),
            'blueprint' => [
                'cp' => $item->blueprint['cp'] ?? '',
                'materi' => $item->blueprint['materi'] ?? '',
                'submateri' => $item->blueprint['submateri'] ?? '',
                'indikator' => $item->blueprint['indikator'] ?? '',
                'level' => $item->blueprint['level'] ?? '',
                'bobot' => $item->blueprint['bobot'] ?? null,
            ],
            'stem' => (string) $item->stem,
            'options' => (object) ($item->options ?? []),
            'answer_key' => (string) $item->answer_key,
            'scoring_guide' => (string) $item->scoring_guide,
            'image_map' => (object) collect($item->images ?? [])->mapWithKeys(static fn (int $id): array => [(string) $id => route('packages.files.download', [$item->package_id, $id]).'?inline=1'])->all(),
            'images' => self::unreferencedImages($item),
            'missing' => $item->missingFields(),
            'reviewed_at' => $item->reviewed_at?->toIso8601String(),
            'resubmitted_at' => $item->resubmitted_at?->toIso8601String(),
            'version' => $item->revisions->max('version') ?? 1,
            'reviews' => $item->reviews->map(static fn (ItemReview $r): array => [
                'id' => $r->id,
                'decision' => $r->decision->value,
                'decision_label' => $r->decision->label(),
                'note' => $r->note,
                'checklist' => $r->checklist,
                'validator' => $r->validator->name,
                'reviewed_at' => $r->reviewed_at->toIso8601String(),
            ])->values()->all(),
            'revisions' => $item->revisions->map(static fn ($rev): array => [
                'id' => $rev->id,
                'version' => $rev->version,
                'source' => $rev->source,
                'uploaded_at' => $rev->uploaded_at->toIso8601String(),
                'uploader' => $rev->uploader->name,
            ])->values()->all(),
        ];
    }

    /**
     * Bacaan bersama butir ini (isi, rentang nomor, peta gambar) atau null.
     *
     * @param  \Illuminate\Support\Collection<int, QuestionItem>|null  $all  seluruh butir paket (menghindari kueri tambahan)
     * @return array<string, mixed>|null
     */
    private static function passage(QuestionItem $item, ?\Illuminate\Support\Collection $all): ?array
    {
        if ($item->passage_id === null || $item->passage === null) {
            return null;
        }

        $numbers = self::passageNumbers((int) $item->passage_id, $all);

        return [
            'id' => $item->passage->id,
            'body' => $item->passage->body,
            'range' => \App\Models\QuestionPassage::rangeLabel($numbers),
            'numbers' => $numbers,
            'image_map' => (object) collect($item->passage->images ?? [])->mapWithKeys(static fn (int $id): array => [(string) $id => route('packages.files.download', [$item->package_id, $id]).'?inline=1'])->all(),
        ];
    }

    /**
     * Rentang bacaan milik soal sebelumnya bila butir ini belum punya bacaan (untuk tombol "pakai bacaan soal sebelumnya").
     *
     * @param  \Illuminate\Support\Collection<int, QuestionItem>|null  $all
     */
    private static function previousPassageRange(QuestionItem $item, ?\Illuminate\Support\Collection $all): ?string
    {
        if ($item->passage_id !== null || $all === null) {
            return null;
        }

        $previous = $all->firstWhere('number', $item->number - 1);

        return $previous?->passage_id === null ? null : \App\Models\QuestionPassage::rangeLabel(self::passageNumbers((int) $previous->passage_id, $all));
    }

    /**
     * @param  \Illuminate\Support\Collection<int, QuestionItem>|null  $all
     * @return list<int>
     */
    private static function passageNumbers(int $passageId, ?\Illuminate\Support\Collection $all): array
    {
        $numbers = $all !== null
            ? $all->where('passage_id', $passageId)->pluck('number')
            : QuestionItem::query()->where('passage_id', $passageId)->pluck('number');

        return $numbers->map(static fn ($n): int => (int) $n)->sort()->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    public static function file(PackageFile $file): array
    {
        $report = $file->extraction_report ?? [];

        return [
            'id' => $file->id,
            'kind' => $file->kind->value,
            'kind_label' => $file->kind->label(),
            'name' => $file->original_name,
            'size' => $file->size,
            'extraction_status' => $file->extraction_status->value,
            'extraction_label' => $file->extraction_status->label(),
            'error' => $report['error'] ?? null,
            'warnings' => array_values(array_unique([...($report['warnings'] ?? []), ...($report['package_warnings'] ?? [])])),
            'uploaded_at' => $file->created_at?->toIso8601String(),
        ];
    }

    /**
     * URL gambar yang tidak dirujuk penanda ⟦img:ID⟧ pada teks (ditampilkan di bawah soal).
     *
     * @return list<string>
     */
    private static function unreferencedImages(QuestionItem $item): array
    {
        $text = $item->stem.' '.implode(' ', array_filter((array) ($item->options ?? []), 'is_string')).' '.$item->answer_key.' '.$item->scoring_guide.' '.($item->passage?->body ?? '');
        preg_match_all('/⟦img:(\d+)⟧/u', $text, $m);
        $used = array_map('intval', $m[1]);

        return collect($item->images ?? [])
            ->reject(static fn (int $id): bool => in_array($id, $used, true))
            ->map(static fn (int $id): string => route('packages.files.download', [$item->package_id, $id]).'?inline=1')
            ->values()
            ->all();
    }
}
