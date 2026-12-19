<?php

namespace App\Controller;

use App\Repository\ArenaSettingRepository;
use App\Repository\BookingRepository;
use App\Repository\TurfRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class ChatController extends AbstractController
{
    #[Route('/api/turf-chat', name: 'app_turf_chat', methods: ['POST'])]
    public function chat(
        Request $request,
        TurfRepository $turfRepo,
        BookingRepository $bookingRepo,
        ArenaSettingRepository $settingRepo
    ): JsonResponse {
        $data = json_decode($request->getContent(), true);
        $msg = strtolower(trim($data['message'] ?? ''));

        $turfs = $turfRepo->findBy([], ['id' => 'ASC']);
        $setting = $settingRepo->findOneBy([]);
        $today = date('Y-m-d');

        // 1. Check Live Free Slots Today
        if (str_contains($msg, 'slot') || str_contains($msg, 'free') || str_contains($msg, 'available') || str_contains($msg, 'today')) {
            $dayBookings = $bookingRepo->findBy(['bookingDate' => $today]);
            $bookedMap = [];
            foreach ($dayBookings as $b) {
                if (!in_array($b->getStatus(), ['Cancelled', 'Rejected'], true)) {
                    $bookedMap[$b->getPitchpulse()][] = $b->getTimeslot();
                }
            }

            $lines = ["📅 <strong>Available Slots for Today ($today):</strong><br>"];
            foreach ($turfs as $t) {
                $booked = $bookedMap[$t->getName()] ?? [];
                $free = array_values(array_diff($t->getTimeSlots(), $booked));
                $slotText = empty($free) ? '<span class="text-danger">Fully Booked</span>' : implode(', ', array_slice($free, 0, 3));
                $lines[] = "🏟️ <strong>{$t->getName()}</strong> (₹{$t->getPrice()}/hr):<br><span class='text-warning'>{$slotText}</span>";
            }
            return $this->json(['reply' => implode('<br><br>', $lines)]);
        }

        // 2. Check Prices & Arenas
        if (str_contains($msg, 'price') || str_contains($msg, 'rate') || str_contains($msg, 'turf') || str_contains($msg, 'cost')) {
            $lines = ["💰 <strong>PitchPulse Arena Pricing:</strong><br>"];
            foreach ($turfs as $t) {
                $lines[] = "• <strong>{$t->getName()}</strong> ({$t->getZone()}) — <span class='text-warning fw-bold'>₹{$t->getPrice()}/hr</span>";
            }
            return $this->json(['reply' => implode('<br>', $lines)]);
        }

        // 3. Check User's Latest Booking Status
        if (str_contains($msg, 'booking') || str_contains($msg, 'status') || str_contains($msg, 'pass') || str_contains($msg, 'my')) {
            $user = $this->getUser();
            if (!$user) {
                return $this->json(['reply' => 'Please login first to check your booking pass status!']);
            }
            $myBookings = $bookingRepo->findBy(['user' => $user], ['id' => 'DESC'], 2);
            if (empty($myBookings)) {
                return $this->json(['reply' => 'You have no bookings yet! Tap any slot pill on the home page to lock your match.']);
            }
            $lines = ["🎟️ <strong>Your Recent Passes:</strong><br>"];
            foreach ($myBookings as $b) {
                $lines[] = "• <strong>#PP-{$b->getId()}</strong> — {$b->getPitchpulse()} ({$b->getBookingDate()}, {$b->getTimeslot()}) ➔ <span class='badge bg-warning text-dark'>{$b->getStatus()}</span>";
            }
            return $this->json(['reply' => implode('<br>', $lines)]);
        }

        // 4. Opening Hours & Facilities
        if (str_contains($msg, 'time') || str_contains($msg, 'hour') || str_contains($msg, 'open') || str_contains($msg, 'facilit')) {
            $hours = $setting ? $setting->getOpeningHours() : '06:00 AM - 11:00 PM';
            $fac = $setting ? $setting->getFacilities() : 'FIFA Pro Grass • Stadium LED Floodlights • Parking';
            return $this->json([
                'reply' => "⏰ <strong>Opening Hours:</strong> {$hours}<br><br>✨ <strong>Facilities:</strong> {$fac}"
            ]);
        }

        // 5. Cancel / Payment Info
        if (str_contains($msg, 'cancel') || str_contains($msg, 'pay') || str_contains($msg, 'stripe') || str_contains($msg, 'upi')) {
            return $this->json([
                'reply' => "💳 <strong>Payments & Cancellation:</strong><br>• We support <strong>UPI QR</strong>, <strong>Card</strong> & <strong>Stripe</strong>.<br>• You can cancel upcoming matches anytime from <strong>My Bookings</strong> to release the slot."
            ]);
        }

        // Default Friendly Concierge Greeting
        return $this->json([
            'reply' => "Vanakkam! ⚽ I'm <strong>PitchBot</strong>, your Royal Arena Concierge.<br>Ask me about <strong>Today's Free Slots</strong>, <strong>Turf Prices</strong>, <strong>Opening Hours</strong>, or <strong>My Booking Status</strong>!"
        ]);
    }
}