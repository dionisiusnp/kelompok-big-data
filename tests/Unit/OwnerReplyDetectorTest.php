<?php

namespace Tests\Unit;

use App\Support\OwnerReplyDetector;
use PHPUnit\Framework\TestCase;

class OwnerReplyDetectorTest extends TestCase
{
    public function test_real_owner_reply_is_detected(): void
    {
        $text = 'Hi kak, terima kasih untuk reviewnya 🙏 semoga mendapatkan pengalaman yang berkesan di Universitas Dinamika (Stikom Surabaya) ☺️ …';

        $this->assertTrue(OwnerReplyDetector::isReply($text));
    }

    public function test_thanks_only_is_not_a_reply(): void
    {
        $text = 'Terima kasih Universitas Dinamika atas pengalaman kuliah yang luar biasa selama ini!';

        $this->assertFalse(OwnerReplyDetector::isReply($text));
    }

    public function test_mentioning_campus_name_alone_is_not_a_reply(): void
    {
        $text = 'Universitas Dinamika (Stikom Surabaya) kampus yang nyaman untuk belajar';

        $this->assertFalse(OwnerReplyDetector::isReply($text));
    }

    public function test_prefix_without_campus_marker_is_not_a_reply(): void
    {
        $text = 'Hi kak, makasih ya infonya';

        $this->assertFalse(OwnerReplyDetector::isReply($text));
    }
}
