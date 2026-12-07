<?php

namespace App\Http\Controllers;

use App\Exceptions\DuplicateRunException;
use App\Http\Requests\StoreTopicRunRequest;
use App\Jobs\RunTopicModelingJob;
use App\Models\DatasetVersion;
use App\Models\TopicRun;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

class TopicRunController extends Controller
{
    public function store(StoreTopicRunRequest $request): JsonResponse|RedirectResponse
    {
        $algorithm = $request->input('algorithm');

        try {
            $this->guardNoActiveRun($algorithm);
        } catch (DuplicateRunException $e) {
            if ($request->wantsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return redirect()->route('admin.index')->with('error', $e->getMessage());
        }

        $datasetVersion = DatasetVersion::latest('id')->first();

        $params = $algorithm === 'lda'
            ? ['k' => (int) $request->input('k'), 'mode' => $request->input('mode', 'single')]
            : ['min_topic_size' => (int) $request->input('min_topic_size')];

        if ($algorithm === 'lda' && $params['mode'] === 'search') {
            $params['k_min'] = (int) $request->input('k_min', 3);
            $params['k_max'] = (int) $request->input('k_max', 10);
        }

        $run = TopicRun::create([
            'algorithm' => $algorithm,
            'params' => $params,
            'seed' => (int) $request->input('seed'),
            'dataset_version_id' => $datasetVersion->id,
            'status' => 'pending',
            'is_active' => false,
        ]);

        RunTopicModelingJob::dispatch($run->id);

        if ($request->wantsJson()) {
            return response()->json(['message' => 'Run dijadwalkan.', 'run' => $run], 202);
        }

        return redirect()->route('admin.index')->with(
            'success',
            "Run #{$run->id} ({$algorithm}) dijadwalkan. Pastikan `php artisan queue:work` jalan supaya terproses."
        );
    }

    private function guardNoActiveRun(string $algorithm): void
    {
        $exists = TopicRun::where('algorithm', $algorithm)
            ->whereIn('status', ['pending', 'running'])
            ->exists();

        if ($exists) {
            throw new DuplicateRunException("Sudah ada run {$algorithm} yang sedang berjalan.");
        }
    }
}
