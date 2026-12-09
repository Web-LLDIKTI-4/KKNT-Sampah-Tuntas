<?php

namespace Tests\Unit;

use App\Support\WordCount;
use PHPUnit\Framework\TestCase;

class WordCountTest extends TestCase
{
    public function test_counts_numbers_entities_and_adjacent_tags(): void
    {
        $this->assertSame(4, WordCount::fromHtml('<p>satu</p><p>dua</p><ul><li>tiga</li><li>4</li></ul>'));
        $this->assertSame(5, WordCount::fromHtml('<p>Oktober&nbsp;2026 kami (KKNT) – 3</p>'));
        $this->assertSame(0, WordCount::fromHtml('<p><br></p>'));
        $this->assertSame(0, WordCount::fromHtml(null));
    }

    public function test_two_hundred_words_with_numbers_pass_minimum(): void
    {
        $html = '<p>'.implode(' ', array_map(fn ($i) => $i % 2 ? "kata$i" : (string) $i, range(1, 200))).'</p>';
        $this->assertSame(200, WordCount::fromHtml($html));
    }
}
