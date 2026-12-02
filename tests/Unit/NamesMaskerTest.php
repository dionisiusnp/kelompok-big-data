<?php

namespace Tests\Unit;

use App\Support\NamesMasker;
use PHPUnit\Framework\TestCase;

class NamesMaskerTest extends TestCase
{
    public function test_two_word_name_masked_to_initials(): void
    {
        $this->assertSame('B.S.', NamesMasker::maskReviewerName('Budi Santoso'));
    }

    public function test_single_word_name_masked(): void
    {
        $this->assertSame('A.', NamesMasker::maskReviewerName('Anwar'));
    }

    public function test_null_or_empty_name_becomes_anonim(): void
    {
        $this->assertSame('Anonim', NamesMasker::maskReviewerName(null));
        $this->assertSame('Anonim', NamesMasker::maskReviewerName('   '));
    }

    public function test_staff_mention_masked_in_review_text(): void
    {
        $result = NamesMasker::maskStaffMentions('Dosen Bambang Suprapto kurang jelas menyampaikan materi kuliah');

        $this->assertSame('Dosen B.S. kurang jelas menyampaikan materi kuliah', $result);
    }

    public function test_text_without_staff_mention_unchanged(): void
    {
        $text = 'Kampusnya bagus dan nyaman untuk belajar';

        $this->assertSame($text, NamesMasker::maskStaffMentions($text));
    }
}
