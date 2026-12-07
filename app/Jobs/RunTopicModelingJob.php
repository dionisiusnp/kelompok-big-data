<?php

namespace App\Jobs;

use App\Models\DatasetVersion;
use App\Models\Topic;
use App\Models\TopicDocument;
use App\Models\TopicRun;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;

class RunTopicModelingJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 1800;

    public int $tries = 1;

    public function __construct(public int $runId) {}

    public function handle(): void
    {
        $run = TopicRun::find($this->runId);

        if (! $run) {
            return;
        }

        $run->update(['status' => 'running']);

        $datasetVersion = $run->datasetVersion;
        $argv = $this->buildArgv($run, $datasetVersion);

        $result = Process::timeout($this->timeout)->run($argv);

        if (! $result->successful()) {
            $run->update(['status' => 'failed']);

            return;
        }

        $decoded = json_decode($result->output(), true);

        if (json_last_error() !== JSON_ERROR_NONE || ($decoded['status'] ?? null) !== 'ok') {
            $run->update(['status' => 'failed']);

            return;
        }

        try {
            DB::transaction(fn () => $this->persistResult($run, $decoded));
        } catch (\Throwable $e) {
            $run->update(['status' => 'failed']);
        }
    }

    private function persistResult(TopicRun $run, array $decoded): void
    {
        if (($decoded['mode'] ?? null) === 'search') {
            $run->update([
                'n_docs' => $decoded['n_docs'] ?? null,
                'metrics' => [
                    'search_results' => $decoded['search_results'] ?? [],
                    'selected_k' => $decoded['selected_k'] ?? null,
                    'reason' => $decoded['reason'] ?? null,
                ],
                'status' => 'completed',
            ]);

            return;
        }

        foreach ($decoded['topics'] ?? [] as $topicData) {
            $topic = Topic::create([
                'run_id' => $run->id,
                'topic_no' => $topicData['topic_no'],
                'keywords' => $topicData['keywords'] ?? [],
                'share_pct' => $topicData['share_pct'] ?? 0,
            ]);

            foreach ($topicData['doc_ids'] ?? [] as $cleanId) {
                TopicDocument::create([
                    'run_id' => $run->id,
                    'clean_id' => $cleanId,
                    'topic_id' => $topic->id,
                ]);
            }
        }

        $run->update([
            'n_docs' => $decoded['n_docs'] ?? null,
            'metrics' => $decoded['metrics'] ?? [],
            'status' => 'completed',
        ]);

        TopicRun::where('algorithm', $run->algorithm)
            ->where('id', '!=', $run->id)
            ->update(['is_active' => false]);

        $run->update(['is_active' => true]);
    }

    private function pythonBin(): string
    {
        $venvPython = base_path('ml/.venv/bin/python3');

        return is_file($venvPython) ? $venvPython : 'python3';
    }

    private function buildArgv(TopicRun $run, DatasetVersion $datasetVersion): array
    {
        $params = $run->params;

        if ($run->algorithm === 'lda') {
            $corpusPath = storage_path("app/corpus/lda_{$datasetVersion->id}.jsonl");

            $argv = [
                $this->pythonBin(), base_path('ml/run_lda.py'),
                '--corpus', $corpusPath,
                '--seed', (string) $run->seed,
                '--dataset-version', (string) $datasetVersion->id,
            ];

            if (($params['mode'] ?? null) === 'search') {
                $argv[] = '--search';
                $argv[] = '--k-min';
                $argv[] = (string) ($params['k_min'] ?? 3);
                $argv[] = '--k-max';
                $argv[] = (string) ($params['k_max'] ?? 10);
            } else {
                $argv[] = '--k';
                $argv[] = (string) $params['k'];
            }

            return $argv;
        }

        $corpusPath = storage_path("app/corpus/bertopic_{$datasetVersion->id}.jsonl");

        return [
            $this->pythonBin(), base_path('ml/run_bertopic.py'),
            '--corpus', $corpusPath,
            '--min-topic-size', (string) $params['min_topic_size'],
            '--seed', (string) $run->seed,
            '--dataset-version', (string) $datasetVersion->id,
        ];
    }
}
