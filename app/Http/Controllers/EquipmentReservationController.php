<?php

namespace App\Http\Controllers;

use App\Services\EquipmentReservations;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EquipmentReservationController extends Controller
{
    public function __construct(private EquipmentReservations $reservations) {}

    public function reserve(Request $request): Response
    {
        $this->authorizeRole($request, 'staff');
        $data = $request->validate([
            'title_id' => 'required|integer|exists:titles,id',
            'starts_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.now(config('library.timezone'))->toDateString()],
            'ends_on' => 'required|date_format:Y-m-d|after_or_equal:starts_on',
        ]);
        $id = $this->reservations->book($request->user()->id, (int) $data['title_id'], $data['starts_on'], $data['ends_on']);

        return $this->api($request)
            ? response()->json(['id' => $id], 201)
            : redirect()->route('reading')->with('status', __('Equipment reserved.'));
    }

    public function cancelReservation(Request $request, int $id): Response
    {
        $this->reservations->cancel($request->user()->id, $id);

        return $this->written($request, ['status' => 'cancelled'], __('Reservation cancelled.'));
    }
}
