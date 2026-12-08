<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateLaporanFieldRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'laporan_harian_id' => ['required', 'exists:db_makelaran.laporan_harian,id'],
            'pinjam_modal_kasir' => ['nullable', 'numeric', 'min:0'],
            'tambahan_modal' => ['nullable', 'numeric', 'min:0'],
            'setor_laba_mkl' => ['nullable', 'integer'],
            'setor_modal_mkl' => ['nullable', 'numeric', 'min:0'],
            'pembulatan' => ['nullable', 'integer', 'between:-99,99'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'setor_laba_mkl.integer' => 'Setor Laba Makelar harus berupa bilangan bulat (boleh negatif untuk koreksi).',
            'pembulatan.integer' => 'Pembulatan harus berupa bilangan bulat antara -99 sampai 99.',
            'pembulatan.between' => 'Pembulatan harus berada di antara -99 sampai 99.',
        ];
    }
}
