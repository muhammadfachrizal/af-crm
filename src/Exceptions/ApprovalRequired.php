<?php

namespace VentureDrake\LaravelCrm\Exceptions;

use Illuminate\Http\Request;
use VentureDrake\LaravelCrm\Models\Approval;

/** Dilempar saat sebuah tindakan butuh persetujuan. Di API otomatis menjadi respons 409 `approval_required`. */
class ApprovalRequired extends \DomainException
{
    public function __construct(public Approval $approval, string $message)
    {
        parent::__construct($message);
    }

    public function render(Request $request)
    {
        return response()->json([
            'message' => $this->getMessage(),
            'code' => 'approval_required',
            'approval_id' => $this->approval->external_id,
        ], 409);
    }
}
