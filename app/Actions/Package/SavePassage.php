<?php

declare(strict_types=1);

namespace App\Actions\Package;

use App\Exceptions\WorkflowException;
use App\Models\PackageFile;
use App\Models\QuestionItem;
use App\Models\QuestionPassage;
use App\Models\User;
use App\Support\ActivityLogger;
use App\Support\ItemContent;
use Illuminate\Support\Facades\DB;

/**
 * Mengelola bacaan bersama sebuah nomor soal: ubah isi bacaan (berlaku untuk seluruh nomor pengguna bacaan itu),
 * buat bacaan baru, ikut bacaan soal sebelumnya, atau lepas dari bacaan. Kelompok selalu berupa nomor berurutan.
 */
final class SavePassage
{
    /**
     * @param  string|null  $action  'join_previous' | 'detach' | null
     * @param  string|null  $body  isi bacaan (null = tidak diubah)
     */
    public function handle(QuestionItem $item, User $by, ?string $action, ?string $body): void
    {
        if (($action === null || $action === '') && $body === null) {
            return;
        }

        DB::transaction(function () use ($item, $by, $action, $body): void {
            $item = QuestionItem::query()->lockForUpdate()->findOrFail($item->id);

            if ($action === 'detach') {
                $this->detach($item, $by);

                return;
            }

            if ($action === 'join_previous') {
                $this->joinPrevious($item, $by);

                return;
            }

            $this->saveBody($item, $by, ItemContent::text((string) $body, 20000));
        });
    }

    private function detach(QuestionItem $item, User $by): void
    {
        if ($item->passage_id === null) {
            return;
        }

        $numbers = QuestionItem::query()->where('passage_id', $item->passage_id)->pluck('number')->map(fn ($n): int => (int) $n);

        if ($item->number !== $numbers->min() && $item->number !== $numbers->max()) {
            throw new WorkflowException('Hanya soal pertama atau terakhir pada kelompok bacaan yang dapat dilepas, agar nomor dalam satu bacaan tetap berurutan.');
        }

        $item->update(['passage_id' => null]);
        QuestionPassage::pruneOrphans($item->package_id);
        ActivityLogger::log('passage.detached', $item->package, ['number' => $item->number], $by);
    }

    private function joinPrevious(QuestionItem $item, User $by): void
    {
        if ($item->passage_id !== null) {
            throw new WorkflowException('Nomor ini sudah memiliki bacaan. Lepaskan dulu sebelum memakai bacaan soal sebelumnya.');
        }

        $previous = QuestionItem::query()->where('package_id', $item->package_id)->where('number', $item->number - 1)->first();

        if ($previous === null || $previous->passage_id === null) {
            throw new WorkflowException('Soal sebelumnya tidak memiliki bacaan.');
        }

        $item->update(['passage_id' => $previous->passage_id]);
        ActivityLogger::log('passage.joined', $item->package, ['number' => $item->number, 'with' => $previous->number], $by);
    }

    private function saveBody(QuestionItem $item, User $by, string $body): void
    {
        $passage = $item->passage_id === null ? null : QuestionPassage::query()->find($item->passage_id);

        if ($passage === null) {
            if ($body === '') {
                return;
            }

            $passage = QuestionPassage::query()->create(['package_id' => $item->package_id, 'body' => $body, 'images' => $this->images($item->package_id, $body)]);
            $item->update(['passage_id' => $passage->id]);
            ActivityLogger::log('passage.created', $item->package, ['number' => $item->number], $by);

            return;
        }

        if ($body === '') {
            throw new WorkflowException('Bacaan tidak boleh kosong. Gunakan "Lepas dari bacaan" bila soal ini tidak memakai bacaan.');
        }

        if ($body === $passage->body) {
            return;
        }

        $passage->update(['body' => $body, 'images' => $this->images($item->package_id, $body)]);
        ActivityLogger::log('passage.updated', $item->package, ['number' => $item->number], $by);
    }

    /**
     * @return list<int>|null  id gambar pada penanda ⟦img:ID⟧ yang benar milik paket ini
     */
    private function images(int $packageId, string $body): ?array
    {
        preg_match_all('/⟦img:(\d+)⟧/u', $body, $m);
        $ids = array_values(array_unique(array_map('intval', $m[1])));

        if ($ids === []) {
            return null;
        }

        return PackageFile::query()->where('package_id', $packageId)->whereIn('id', $ids)->pluck('id')->map(fn ($id): int => (int) $id)->values()->all() ?: null;
    }
}
