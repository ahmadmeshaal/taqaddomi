<?php

namespace Database\Seeders\Demo;

use App\Models\Media\MediaAsset;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class PrivateMedia
{
    public function populate(Dataset $d): void
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGOQqCwAAAGuAQKmSGdoAAAAAElFTkSuQmCC');
        foreach ($d->publicUsers as $i => $user) {
            foreach (['png' => $png, 'pdf' => $this->pdf($i)] as $ext => $bytes) {
                $digest = hash('sha256', $bytes);
                $path = sprintf('demo-fixtures/%s/%s/%s.%s', config('demo.database'), $user->username, $digest, $ext);
                $disk = Storage::disk('local');
                if ($disk->exists($path)) {
                    if (hash('sha256', $disk->get($path)) !== $digest) {
                        throw new RuntimeException('Demo fixture path collision.');
                    }
                } elseif (! $disk->put($path, $bytes, 'private')) {
                    throw new RuntimeException('Cannot write private demo fixture.');
                }
                $asset = MediaAsset::factory()->create(['uploaded_by' => $user->id, 'storage_path' => $path,
                    'original_filename' => 'practice.'.$ext, 'size_bytes' => strlen($bytes), 'checksum' => $digest,
                    'mime_type' => $ext === 'pdf' ? 'application/pdf' : 'image/png', 'processing_status' => 'ready'] + $d->stamp(82));
                if ($ext === 'png') {
                    $d->images[$user->id] = $asset->id;
                    $user->forceFill(['avatar_media_id' => $asset->id, 'updated_at' => $d->ago(82)])->save();
                } else {
                    $d->documents[$user->id] = $asset->id;
                }
            }
        }
    }

    private function pdf(int $number): string
    {
        $text = 'BT /F1 18 Tf 32 720 Td (Fictional practice workbook '.($number + 1).') Tj ET';
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>', '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>', '<< /Length '.strlen($text)." >>\nstream\n$text\nendstream",
        ];
        $pdf = "%PDF-1.4\n";
        $xref = "0000000000 65535 f \n";
        foreach ($objects as $i => $object) {
            $xref .= sprintf("%010d 00000 n \n", strlen($pdf));
            $pdf .= ($i + 1)." 0 obj\n$object\nendobj\n";
        }

        return $pdf."xref\n0 6\n".$xref."trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n".strlen($pdf)."\n%%EOF\n";
    }
}
