<?php

namespace App\Http\Controllers;

use App\Models\Teacher;
use App\Models\TeacherClassClaim;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Opens the payment proof attached to a paid claim. Receipts show bank
 * details, so they are private: admins see any, teachers only their own.
 */
class ClaimPaymentProofController extends Controller
{
    public function admin(int $id): StreamedResponse
    {
        return $this->show(TeacherClassClaim::findOrFail($id));
    }

    public function teacher(Request $request, int $id): StreamedResponse
    {
        $teacher = Teacher::where('user_id', $request->user()->id)->firstOrFail();

        return $this->show(TeacherClassClaim::where('teacher_id', $teacher->id)->findOrFail($id));
    }

    private function show(TeacherClassClaim $claim): StreamedResponse
    {
        $path = $claim->payment_proof_path;
        $disk = Storage::disk(TeacherClassClaim::PAYMENT_PROOF_DISK);
        abort_unless($path && $disk->exists($path), 404);

        $name = 'payment-proof-'.$claim->claim_number.'.'.pathinfo($path, PATHINFO_EXTENSION);

        return $disk->response($path, $name, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
