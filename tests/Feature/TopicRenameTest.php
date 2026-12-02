<?php

namespace Tests\Feature;

use App\Models\DatasetVersion;
use App\Models\Topic;
use App\Models\TopicRun;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TopicRenameTest extends TestCase
{
    use RefreshDatabase;

    private function makeTopic(): Topic
    {
        $dataset = DatasetVersion::create(['snapshot_at' => now(), 'n_reviews_clean' => 10, 'n_lda_docs' => 10, 'n_bertopic_docs' => 10]);
        $run = TopicRun::create([
            'algorithm' => 'lda', 'params' => [], 'seed' => 1,
            'dataset_version_id' => $dataset->id, 'metrics' => [], 'status' => 'completed', 'is_active' => true,
        ]);

        return Topic::create(['run_id' => $run->id, 'topic_no' => 0, 'keywords' => ['bagus'], 'share_pct' => 100.0]);
    }

    public function test_positive_admin_can_rename_topic_and_it_persists(): void
    {
        $topic = $this->makeTopic();
        $user = User::factory()->create();

        $response = $this->actingAs($user)->patchJson("/topics/{$topic->id}", [
            'label' => 'Layanan Akademik & Dosen',
        ]);

        $response->assertOk();
        $topic->refresh();
        $this->assertSame('Layanan Akademik & Dosen', $topic->label);
        $this->assertSame('manual', $topic->label_source);
    }

    public function test_negative_empty_label_rejected(): void
    {
        $topic = $this->makeTopic();
        $user = User::factory()->create();

        $response = $this->actingAs($user)->patchJson("/topics/{$topic->id}", ['label' => '']);

        $response->assertStatus(422);
    }

    public function test_negative_label_over_80_chars_rejected(): void
    {
        $topic = $this->makeTopic();
        $user = User::factory()->create();

        $response = $this->actingAs($user)->patchJson("/topics/{$topic->id}", [
            'label' => str_repeat('a', 81),
        ]);

        $response->assertStatus(422);
    }

    public function test_negative_rename_without_login_rejected(): void
    {
        $topic = $this->makeTopic();

        $response = $this->patchJson("/topics/{$topic->id}", ['label' => 'Coba Ubah']);

        $response->assertStatus(401);
        $topic->refresh();
        $this->assertNull($topic->label);
    }
}
