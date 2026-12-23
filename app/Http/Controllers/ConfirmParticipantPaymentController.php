<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Participant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ConfirmParticipantPaymentController extends Controller
{
    public function __invoke(Request $request, Participant $participant): RedirectResponse
    {
        $this->authorize('update', $participant);

        if ($participant->payment_confirmed_at) {
            $participant->cancelPaymentConfirmation();
        } else {
            $participant->confirmPayment();
        }

        return back();
    }
}
