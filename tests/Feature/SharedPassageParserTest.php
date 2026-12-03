<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Documents\ExamDocxParser;
use Tests\TestCase;

final class SharedPassageParserTest extends TestCase
{
    /**
     * @param  array{num_id: int, level: int, fmt: string}|null  $list
     * @return array<string, mixed>
     */
    private static function block(string $text, ?array $list = null, bool $red = false): array
    {
        return ['text' => $text, 'bold' => false, 'list' => $list, 'runs' => [['t' => $text, 'red' => $red]], 'images' => []];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function document(string $marker): array
    {
        $q = ['num_id' => 1, 'level' => 0, 'fmt' => 'decimal'];
        $o = ['num_id' => 2, 'level' => 0, 'fmt' => 'upperLetter'];
        $o2 = ['num_id' => 3, 'level' => 0, 'fmt' => 'upperLetter'];
        $o3 = ['num_id' => 4, 'level' => 0, 'fmt' => 'upperLetter'];

        return [
            self::block('Pilihan Ganda'),
            self::block($marker),
            self::block('Sven kommt aus Deutschland.'),
            self::block('Sabines Schule ist ein Hotel.'),
            self::block('Wo lebt Sven?', $q),
            self::block('In Husum', $o, true),
            self::block('In Berlin', $o),
            self::block('Wer unterrichtet?', $q),
            self::block('Eltern', $o2),
            self::block('Köche', $o2, true),
            self::block('Soal tanpa bacaan', $q),
            self::block('Ja', $o3, true),
            self::block('Nein', $o3),
        ];
    }

    public function test_marker_collects_passage_text_and_range(): void
    {
        $parser = new ExamDocxParser;
        $result = $parser->parse(self::document('Bacaan untuk nomor 1–2'));

        $this->assertCount(1, $result['passages']);
        $this->assertSame(1, $result['passages'][0]['from']);
        $this->assertSame(2, $result['passages'][0]['to']);
        $this->assertStringContainsString('Sven kommt aus Deutschland.', $result['passages'][0]['stem']);
        $this->assertStringContainsString('Sabines Schule', $result['passages'][0]['stem']);
        $this->assertSame('Wo lebt Sven?', $result['items'][1]['stem']);
        $this->assertSame('A', $result['items'][1]['answer_key']);
        $this->assertCount(3, $result['items']);
        $this->assertSame([], $result['warnings']);
    }

    public function test_marker_variants_and_mismatch_warning(): void
    {
        $parser = new ExamDocxParser;

        foreach (['Bacaan nomor 1 dan 2', 'Bacaan soal no. 1 s.d. 2', 'BACAAN UNTUK NOMOR 1 - 2:'] as $marker) {
            $result = $parser->parse(self::document($marker));
            $this->assertSame([1, 2], [$result['passages'][0]['from'], $result['passages'][0]['to']], $marker);
        }

        $wrong = $parser->parse(self::document('Bacaan untuk nomor 2–3'));
        $this->assertNotEmpty(array_filter($wrong['warnings'], static fn (string $w): bool => str_contains($w, 'bernomor 1')));
    }

    public function test_plain_text_is_not_a_marker(): void
    {
        $result = (new ExamDocxParser)->parse(self::document('Bacaan berikut untuk soal'));

        $this->assertSame([], $result['passages']);
    }
}
