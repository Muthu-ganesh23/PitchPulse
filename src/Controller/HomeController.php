<?php

namespace App\Controller;

use App\Entity\Booking;
use App\Repository\ArenaSettingRepository;
use App\Repository\BookingRepository;
use App\Repository\TurfRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class HomeController extends AbstractController
{
    public static function isSlotExpired(string $bookingDate, string $timeslot): bool
    {
        date_default_timezone_set('Asia/Kolkata');
        $parts = explode('-', $timeslot);
        $endTimeStr = trim($parts[1] ?? '11:59 PM');
        $endTimestamp = strtotime("$bookingDate $endTimeStr");
        return $endTimestamp !== false && $endTimestamp < time();
    }

    #[Route('/', name: 'app_home')]
    public function index(
        Request $request,
        BookingRepository $bookingRepo,
        TurfRepository $turfRepo,
        ArenaSettingRepository $settingRepo
    ): Response {
        $turfs = $turfRepo->findBy([], ['id' => 'ASC']);
        $setting = $settingRepo->findOneBy([]);
        $selectedDate = $request->query->get('date', date('Y-m-d'));

        if ($request->isMethod('POST')) {
            $turfName = $request->request->get('turf_name');
            $sportType = $request->request->get('sport_type');
            $bookingDate = $request->request->get('booking_date');
            $timeSlot = $request->request->get('time_slot');
            $price = (int) $request->request->get('price');

            $existing = $bookingRepo->findBy([
                'pitchpulse' => $turfName,
                'bookingDate' => $bookingDate,
                'timeslot' => $timeSlot,
            ]);

            foreach ($existing as $ex) {
                if (!in_array($ex->getStatus(), ['Cancelled', 'Rejected'], true)) {
                    $this->addFlash('error', "Sorry! $turfName ($timeSlot on $bookingDate) is already booked.");
                    return $this->redirectToRoute('app_home', ['date' => $bookingDate]);
                }
            }

            $request->getSession()->set('pending_booking', [
                'turfName' => $turfName,
                'sportType' => $sportType,
                'bookingDate' => $bookingDate,
                'timeSlot' => $timeSlot,
                'price' => $price,
            ]);

            return $this->redirectToRoute('app_payment');
        }

        $dayBookings = $bookingRepo->findBy(['bookingDate' => $selectedDate]);
        $bookedMap = [];
        foreach ($dayBookings as $b) {
            if (!in_array($b->getStatus(), ['Cancelled', 'Rejected'], true)) {
                $bookedMap[$b->getPitchpulse()][] = $b->getTimeslot();
            }
        }

        return $this->render('home/index.html.twig', [
            'turfs' => $turfs,
            'setting' => $setting,
            'selectedDate' => $selectedDate,
            'bookedMap' => $bookedMap,
        ]);
    }

    #[Route('/payment', name: 'app_payment')]
    public function payment(Request $request, EntityManagerInterface $em): Response
    {
        $pending = $request->getSession()->get('pending_booking');
        if (!$pending) {
            return $this->redirectToRoute('app_home');
        }

        $stripeSecret = $_ENV['STRIPE_SECRET_KEY'] ?? '';

        if ($request->isMethod('POST')) {
            $paymentMethod = $request->request->get('payment_method', 'UPI QR');

            // Option A: Stripe Hosted Checkout Flow
            if ($paymentMethod === 'Stripe') {
                if ($stripeSecret === '') {
                    $this->addFlash('error', 'STRIPE_SECRET_KEY missing in .env file!');
                    return $this->redirectToRoute('app_payment');
                }

                $successUrl = $this->generateUrl('app_stripe_success', [], UrlGeneratorInterface::ABSOLUTE_URL) . '?session_id={CHECKOUT_SESSION_ID}';
                $cancelUrl = $this->generateUrl('app_payment', [], UrlGeneratorInterface::ABSOLUTE_URL);

                $postFields = http_build_query([
                    'mode' => 'payment',
                    'success_url' => $successUrl,
                    'cancel_url' => $cancelUrl,
                    'customer_email' => $this->getUser()?->getUserIdentifier(),
                    'line_items[0][price_data][currency]' => 'inr',
                    'line_items[0][price_data][product_data][name]' => $pending['turfName'] . ' (' . $pending['timeSlot'] . ')',
                    'line_items[0][price_data][product_data][description]' => $pending['sportType'] . ' • Match Date: ' . $pending['bookingDate'],
                    'line_items[0][price_data][unit_amount]' => $pending['price'] * 100,
                    'line_items[0][quantity]' => 1,
                ]);

                $ch = curl_init('https://api.stripe.com/v1/checkout/sessions');
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_USERPWD => $stripeSecret . ':',
                    CURLOPT_POST => true,
                    CURLOPT_POSTFIELDS => $postFields,
                ]);
                $response = curl_exec($ch);
                $curlErr = curl_error($ch);
                curl_close($ch);

                $sessionData = json_decode((string) $response, true);

                if (!empty($sessionData['url'])) {
                    return $this->redirect($sessionData['url']);
                }

                $errMsg = $sessionData['error']['message'] ?? ($curlErr ?: 'Unable to start Stripe Checkout.');
                $this->addFlash('error', 'Stripe Error: ' . $errMsg);
                return $this->redirectToRoute('app_payment');
            }

            // Option B: Direct UPI QR or Virtual Card Payment
            $txnId = 'PP' . strtoupper(substr(md5(uniqid()), 0, 8));

            $booking = new Booking();
            $booking->setPitchpulse($pending['turfName']);
            $booking->setSportType($pending['sportType']);
            $booking->setBookingDate($pending['bookingDate']);
            $booking->setTimeslot($pending['timeSlot']);
            $booking->setPrice($pending['price']);
            $booking->setPaymentMethod($paymentMethod);
            $booking->setTransactionId($txnId);
            $booking->setStatus('Confirmed');
            $booking->setUser($this->getUser());

            $em->persist($booking);
            $em->flush();

            $request->getSession()->remove('pending_booking');
            $request->getSession()->set('celebrate_booking', true);
            $this->addFlash('success', "Payment Successful ($paymentMethod • TXN: $txnId)! Your turf slot is confirmed.");
            return $this->redirectToRoute('app_my_bookings');
        }

        return $this->render('home/payment.html.twig', [
            'booking' => $pending,
            'has_stripe' => $stripeSecret !== '',
        ]);
    }

    #[Route('/payment/stripe-success', name: 'app_stripe_success')]
    public function stripeSuccess(Request $request, EntityManagerInterface $em): Response
    {
        $pending = $request->getSession()->get('pending_booking');
        $sessionId = $request->query->get('session_id', '');
        $stripeSecret = $_ENV['STRIPE_SECRET_KEY'] ?? '';

        if (!$pending || $sessionId === '' || $stripeSecret === '') {
            return $this->redirectToRoute('app_home');
        }

        // Verify payment status directly with Stripe API
        $ch = curl_init('https://api.stripe.com/v1/checkout/sessions/' . urlencode($sessionId));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_USERPWD => $stripeSecret . ':',
        ]);
        $response = curl_exec($ch);
        curl_close($ch);

        $sessionData = json_decode((string) $response, true);

        if (($sessionData['payment_status'] ?? '') !== 'paid') {
            $this->addFlash('error', 'Payment not completed or verification failed.');
            return $this->redirectToRoute('app_payment');
        }

        $txnId = $sessionData['payment_intent'] ?? substr($sessionId, 0, 18);

        $booking = new Booking();
        $booking->setPitchpulse($pending['turfName']);
        $booking->setSportType($pending['sportType']);
        $booking->setBookingDate($pending['bookingDate']);
        $booking->setTimeslot($pending['timeSlot']);
        $booking->setPrice($pending['price']);
        $booking->setPaymentMethod('Stripe Card');
        $booking->setTransactionId($txnId);
        $booking->setStatus('Confirmed');
        $booking->setUser($this->getUser());

        $em->persist($booking);
        $em->flush();

        $request->getSession()->remove('pending_booking');
        $request->getSession()->set('celebrate_booking', true);
        $this->addFlash('success', "Stripe Payment Verified! (TXN: $txnId) • Your turf slot is confirmed.");
        return $this->redirectToRoute('app_my_bookings');
    }

    #[Route('/about', name: 'app_about')]
    public function about(): Response
    {
        return $this->render('about/index.html.twig');
    }

    #[Route('/my-bookings', name: 'app_my_bookings')]
    public function myBookings(Request $request, BookingRepository $bookingRepo, EntityManagerInterface $em): Response
    {
        $bookings = $bookingRepo->findBy(
            ['user' => $this->getUser()],
            ['id' => 'DESC']
        );

        $updated = false;
        foreach ($bookings as $b) {
            if (in_array($b->getStatus(), ['Confirmed', 'Approved'], true)
                && self::isSlotExpired($b->getBookingDate(), $b->getTimeslot())) {
                $b->setStatus('Closed');
                $updated = true;
            }
        }
        if ($updated) {
            $em->flush();
        }

        $celebrate = $request->getSession()->get('celebrate_booking', false);
        if ($celebrate) {
            $request->getSession()->remove('celebrate_booking');
        }

        return $this->render('home/bookings.html.twig', [
            'bookings' => $bookings,
            'celebrate' => $celebrate,
        ]);
    }

    #[Route('/cancel-booking/{id}', name: 'app_cancel_booking', methods: ['POST'])]
    public function cancelBooking(Booking $booking, EntityManagerInterface $em): Response
    {
        if ($booking->getUser() === $this->getUser() && $booking->getStatus() !== 'Closed') {
            $booking->setStatus('Cancelled');
            $em->flush();
            $this->addFlash('success', "Booking #PP-{$booking->getId()} cancelled. Slot is now open again!");
        }

        return $this->redirectToRoute('app_my_bookings');
    }

    #[Route('/booking-receipt/{id}', name: 'app_booking_receipt')]
    public function receipt(Booking $booking): Response
    {
        if ($booking->getUser() !== $this->getUser() && !$this->isGranted('ROLE_ADMIN')) {
            throw $this->createAccessDeniedException();
        }

        return $this->render('home/receipt.html.twig', [
            'b' => $booking,
        ]);
    }
}