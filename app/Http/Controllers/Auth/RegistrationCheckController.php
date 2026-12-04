<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Rules\RealEmailAddress;
use App\Support\MyKad;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Registration forms check the email and IC while the user is still on the
 * step that asks for them, not only after the final submit (2026-11-30).
 * The submit runs the same checks again; this only tells the user sooner.
 * The answers are the same ones the submit would give, so they reveal
 * nothing new. The route is throttled.
 */
class RegistrationCheckController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['nullable', 'string', 'max:255'],
            'ic' => ['nullable', 'string', 'max:20'],
        ]);

        $errors = [];

        $email = trim((string) ($data['email'] ?? ''));
        if ($email !== '') {
            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors['email'] = 'Please enter a valid email address (e.g. name@example.com).';
            } elseif (User::where('email', $email)->exists()) {
                $errors['email'] = 'This email address is already registered. Please log in or use another email address.';
            } else {
                $check = Validator::make(['email' => $email], ['email' => [new RealEmailAddress]]);
                if ($check->fails()) {
                    $errors['email'] = $check->errors()->first('email');
                }
            }
        }

        $ic = trim((string) ($data['ic'] ?? ''));
        if ($ic !== '') {
            if (strlen(MyKad::digits($ic)) !== 12) {
                $errors['ic'] = 'Please enter the 12-digit IC number in the format XXXXXX-XX-XXXX.';
            } elseif (! MyKad::isValid($ic)) {
                $errors['ic'] = 'This IC number is not valid: the first 6 digits must be a real date of birth (YYMMDD).';
            } elseif (MyKad::isTaken($ic)) {
                $errors['ic'] = 'This IC number is already registered. Please log in, or contact us if this is a mistake.';
            }
        }

        return response()->json(['ok' => $errors === [], 'errors' => $errors]);
    }
}
