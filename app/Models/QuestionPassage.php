<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Bacaan/stimulus bersama untuk beberapa nomor soal berurutan pada satu paket.
 * Rentang nomor tidak disimpan: dihitung dari nomor butir yang memakainya, sehingga ikut benar saat nomor digeser.
 */
class QuestionPassage extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = ['package_id', 'body', 'images'];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['images' => 'array'];
    }

    /**
     * @return BelongsTo<QuestionPackage, $this>
     */
    public function package(): BelongsTo
    {
        return $this->belongsTo(QuestionPackage::class, 'package_id');
    }

    /**
     * @return HasMany<QuestionItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(QuestionItem::class, 'passage_id')->orderBy('number');
    }

    /**
     * Teks rentang, mis. "1–3", "4 dan 5", atau "6".
     *
     * @param  list<int>  $numbers
     */
    public static function rangeLabel(array $numbers): string
    {
        sort($numbers);

        $contiguous = $numbers === range($numbers[0] ?? 0, end($numbers) ?: 0);

        return match (true) {
            $numbers === [] => '',
            count($numbers) === 1 => (string) $numbers[0],
            count($numbers) === 2 => $numbers[0].' dan '.$numbers[1],
            $contiguous => $numbers[0].'–'.end($numbers),
            default => implode(', ', array_slice($numbers, 0, -1)).' dan '.end($numbers),
        };
    }

    /**
     * Hapus bacaan yang tidak lagi dipakai butir mana pun pada paket.
     */
    public static function pruneOrphans(int $packageId): void
    {
        static::query()
            ->where('package_id', $packageId)
            ->whereNotIn('id', QuestionItem::query()->where('package_id', $packageId)->whereNotNull('passage_id')->select('passage_id'))
            ->delete();
    }
}
