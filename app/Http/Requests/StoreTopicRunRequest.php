<?php

namespace App\Http\Requests;

use App\Models\DatasetVersion;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class StoreTopicRunRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'algorithm' => ['required', 'in:lda,bertopic'],
            'k' => ['required_if:algorithm,lda', 'integer', 'min:2'],
            'min_topic_size' => ['required_if:algorithm,bertopic', 'integer', 'min:2'],
            'seed' => ['required', 'integer'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $datasetVersion = DatasetVersion::latest('id')->first();

            if (! $datasetVersion) {
                $validator->errors()->add('dataset_version', 'Belum ada korpus yang dibangun. Jalankan CorpusBuilderService terlebih dahulu.');

                return;
            }

            if ($this->input('algorithm') === 'lda' && $this->filled('k')) {
                $nDocs = $datasetVersion->n_lda_docs;
                if ($nDocs !== null && (int) $this->input('k') > $nDocs) {
                    $validator->errors()->add('k', "K tidak boleh lebih besar dari jumlah dokumen korpus LDA ({$nDocs}).");
                }
            }
        });
    }
}
