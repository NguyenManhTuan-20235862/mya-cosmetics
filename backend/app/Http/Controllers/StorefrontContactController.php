<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorefrontContactRequest;
use App\Services\ConsultationService;
use App\Services\StorefrontSession;

class StorefrontContactController extends Controller
{
    public function __construct(
        private readonly StorefrontSession $session,
        private readonly ConsultationService $consultations,
    ) {}

    public function contact(StorefrontContactRequest $r)
    {
        $this->consultations->submitFromStorefront($r->validated(), $this->session->principal($r));

        return response()->json(['message' => 'Shop đã nhận yêu cầu tư vấn.'], 201);
    }
}
