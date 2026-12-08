<?php

namespace App\Http\Requests;

use App\Models\LaporanHarian;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

class StorePembelianRequest extends FormRequest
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
            'nama_supplier' => ['required', 'string', 'max:255'],
            'harga_total' => ['required', 'numeric', 'min:1'],
            'keterangan' => ['nullable', 'string', 'max:255'],
            'attachment' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'], // Max 5MB
        ];
    }

    /**
     * Configure the validator instance.
     */
    public function withValidator($validator): void
    {
        $validator->after(function () {
            if ($this->has('laporan_harian_id')) {
                $laporan = LaporanHarian::find($this->input('laporan_harian_id'));
                if ($laporan && $laporan->isClosed()) {
                    throw ValidationException::withMessages([
                        'laporan_harian_id' => 'Laporan harian tanggal ini sudah Tutup Laporan. Tidak dapat menambah pembelian.',
                    ]);
                }
            }
        });
    }
}
