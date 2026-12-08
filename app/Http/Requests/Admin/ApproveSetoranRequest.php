<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

class ApproveSetoranRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'confirmed_nominal' => ['required', 'numeric'],
            'bukti' => [
                'required',
                'file',
                'max:5120',
                'mimes:jpg,jpeg,png,pdf',
                'mimetypes:image/jpeg,image/png,application/pdf',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! $value instanceof UploadedFile || ! $value->isValid()) {
                        return;
                    }

                    $realPath = $value->getRealPath();
                    if (! $realPath || ! is_file($realPath)) {
                        $fail('File bukti tidak dapat diverifikasi.');

                        return;
                    }

                    $finfo = new \finfo(FILEINFO_MIME_TYPE);
                    $detectedMime = (string) $finfo->file($realPath);
                    $allowedMimes = ['image/jpeg', 'image/png', 'application/pdf'];

                    if (! in_array($detectedMime, $allowedMimes, true)) {
                        $fail('Isi file bukti (magic bytes) tidak sesuai dengan format JPG, PNG, atau PDF yang diizinkan.');
                    }
                },
            ],
            'catatan' => ['nullable', 'string', 'max:1000'],
            'ada_selisih' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'confirmed_nominal.required' => 'Konfirmasi nominal setoran laba wajib diisi.',
            'confirmed_nominal.numeric' => 'Format nominal setoran laba tidak valid.',
            'bukti.required' => 'Bukti setoran wajib diunggah untuk menyetujui setoran laba.',
            'bukti.file' => 'Bukti setoran harus berupa file yang valid.',
            'bukti.max' => 'Ukuran file bukti maksimal 5 MB.',
            'bukti.mimes' => 'Format file bukti harus JPG, JPEG, PNG, atau PDF.',
            'bukti.mimetypes' => 'Isi file bukti tidak sesuai dengan format JPG, PNG, atau PDF yang diizinkan.',
            'catatan.max' => 'Catatan maksimal 1000 karakter.',
        ];
    }
}
