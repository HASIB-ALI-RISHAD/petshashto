<?php

namespace App\Http\Controllers;

use App\Models\MedicalRecord;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class PrescriptionController extends Controller
{
    public function show(MedicalRecord $record): View
    {
        $record->load([
            'appointment.owner',
            'appointment.invoice',
            'pet',
            'vet.vetProfile',
            'carePlanTasks',
        ]);

        abort_unless(
            $record->isAuthorizedViewer(Auth::user()),
            403,
            'You are not authorized to view this Digital Prescription.'
        );

        return view('prescriptions.show', [
            'record' => $record,
            'appointment' => $record->appointment,
            'pet' => $record->pet,
            'vetUser' => $record->vet,
            'vetProfile' => $record->vet?->vetProfile,
            'groupedTasks' => $record->groupedCarePlanTasks(),
        ]);
    }
}
