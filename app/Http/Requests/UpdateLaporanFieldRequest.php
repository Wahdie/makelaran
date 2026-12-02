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
            'setor_laba_mkl' => ['nullable', 'numeric', 'min:0'],
            'setor_modal_mkl' => ['nullable', 'numeric', 'min:0'],
            'pembulatan' => ['nullable', 'numeric'],
        ];
    }
}
