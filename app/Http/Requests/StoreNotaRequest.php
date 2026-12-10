<?php

namespace App\Http\Requests;

use App\Services\StoreStaffAreaService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Validator;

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
            'items.*.kode_barang' => ['nullable', 'string', 'max:50'],
            'items.*.nama_barang' => ['required', 'string', 'max:255'],
            'items.*.qty' => ['required', 'numeric', 'min:0.01'],
            'items.*.harga_satuan' => ['required', 'numeric', 'min:0'],
            'kasir' => ['required', 'string', 'max:255'],
            'kasir_nip' => ['nullable', 'string', 'max:20'],
            'sales' => ['required', 'string', 'max:255'],
            'kepala_toko' => ['nullable', 'string', 'max:255'],
            'bayar_nominal' => ['nullable', 'numeric', 'min:0'],
            'kembalian' => ['nullable', 'numeric'],
        ];
    }

    /**
     * Validasi server-side bahwa Kasir & Sales berada dalam himpunan area kecil toko login (A2, A3).
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->hasAny(['kasir', 'sales'])) {
                return;
            }

            $user = Auth::guard('makelaran')->user();
            $kodeToko = (string) (session('kode_toko') ?? $user?->kode_toko ?? '');
            if ($kodeToko === '') {
                return;
            }

            $staffService = app(StoreStaffAreaService::class);
            $kasir = trim((string) $this->input('kasir', ''));
            $sales = trim((string) $this->input('sales', ''));

            if ($kasir !== '' && ! $staffService->isValidKasir($kodeToko, $kasir, $user?->nip_kpltoko)) {
                $validator->errors()->add('kasir', 'Kasir yang dipilih tidak termasuk dalam area toko ini.');
            }

            if ($sales !== '' && ! $staffService->isValidSales($kodeToko, $sales, $user?->nip_kpltoko)) {
                $validator->errors()->add('sales', 'User Sales yang dipilih tidak termasuk dalam area toko ini.');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.*.kode_barang.max' => 'Kode barang maksimal 50 karakter.',
            'kasir.required' => 'Kasir wajib dipilih.',
            'sales.required' => 'User Sales wajib dipilih.',
        ];
    }
}
