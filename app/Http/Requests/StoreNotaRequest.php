<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreNotaRequest extends FormRequest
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
            'items' => ['required', 'array', 'min:1'],
            'items.*.nama_barang' => ['required', 'string', 'max:255'],
            'items.*.qty' => ['required', 'numeric', 'min:0.01'],
            'items.*.satuan' => ['nullable', 'string', 'max:50'],
            'items.*.harga_satuan' => ['required', 'numeric', 'min:0'],
            'kasir' => ['nullable', 'string', 'max:255'],
            'sales' => ['required', 'string', 'max:255'],
            'kepala_toko' => ['nullable', 'string', 'max:255'],
            'bayar_nominal' => ['nullable', 'numeric', 'min:0'],
            'kembalian' => ['nullable', 'numeric'],
        ];
    }
}
