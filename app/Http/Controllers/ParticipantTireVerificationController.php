<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Exceptions\InvalidParticipantTiresSignatureException;
use App\Models\Participant;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ParticipantTireVerificationController extends Controller
{
    /**
     * Send a new email verification notification.
     *
     * @return Response
     */
    public function show(Request $request)
    {

        throw_unless($request->hasValidSignature(), new InvalidParticipantTiresSignatureException());

        $participant = Participant::whereUuid($request->registration)->first();

        throw_if(is_null($participant), new InvalidParticipantTiresSignatureException());

        throw_if(md5($participant->uuid) !== $request->input('p'), new InvalidParticipantTiresSignatureException());

        $participant->load(['race', 'tires', 'racingCategory.tire']);

        return view('tire.index', [
            'participant' => $participant,
            'race' => $participant->race,
            'tires' => $participant->tires,
        ]);
    }
}
