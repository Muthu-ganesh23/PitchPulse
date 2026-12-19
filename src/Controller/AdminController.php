<?php

namespace App\Controller;

use App\Entity\ArenaSetting;
use App\Entity\Booking;
use App\Entity\Turf;
use App\Repository\ArenaSettingRepository;
use App\Repository\BookingRepository;
use App\Repository\TurfRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin')]
#[IsGranted('ROLE_ADMIN')]
final class AdminController extends AbstractController
{
    private function seedDefaultsIfEmpty(
        TurfRepository $turfRepo,
        ArenaSettingRepository $settingRepo,
        EntityManagerInterface $em
    ): ArenaSetting {
        $setting = $settingRepo->findOneBy([]);
        if (!$setting) {
            $setting = new ArenaSetting();
            $setting->setDefaultPrice(800);
            $setting->setOpeningHours('06:00 AM - 11:00 PM');
            $setting->setFacilities('FIFA Pro Grass • Stadium LED Floodlights • Valet Parking • Mineral Water • VIP Lounge');
            $setting->setDefaultSlots([
                '06:00 AM - 07:00 AM',
                '07:00 AM - 08:00 AM',
                '05:00 PM - 06:00 PM',
                '06:00 PM - 07:00 PM',
                '07:00 PM - 08:00 PM',
                '08:00 PM - 09:00 PM',
                '09:00 PM - 10:00 PM',
            ]);
            $em->persist($setting);
            $em->flush();
        }

        if ($turfRepo->count([]) === 0) {
            $defaults = [
                [
                    'name' => 'PitchPulse Royal 5v5 Arena',
                    'zone' => 'North Zone • Gate A',
                    'sport' => 'Football • FIFA Pro Grass',
                    'location' => 'Tirunelveli Highground',
                    'price' => 800,
                    'rating' => '4.9',
                    'image' => 'https://images.pexels.com/photos/399187/pexels-photo-399187.jpeg?auto=compress&cs=tinysrgb&w=900',
                    'amenities' => 'Valet Parking • Mineral Water • Pro Bibs & Ball',
                ],
                [
                    'name' => 'PowerPlay Box Cricket Hub',
                    'zone' => 'East Zone • Gate B',
                    'sport' => 'Box Cricket • 360° Arena Net',
                    'location' => 'Palayamkottai Main',
                    'price' => 1000,
                    'rating' => '4.8',
                    'image' => 'https://images.pexels.com/photos/3628912/pexels-photo-3628912.jpeg?auto=compress&cs=tinysrgb&w=900',
                    'amenities' => 'Stadium LED Lights • English Willow Bats • Dugout',
                ],
                [
                    'name' => 'Nellai Champions Multi-Sport',
                    'zone' => 'VIP Dome • Gate C',
                    'sport' => 'Football & Cricket Grand Combo',
                    'location' => 'Vannarpettai Bypass',
                    'price' => 1200,
                    'rating' => '5.0',
                    'image' => 'https://images.pexels.com/photos/46798/the-ball-stadion-football-the-pitch-46798.jpeg?auto=compress&cs=tinysrgb&w=900',
                    'amenities' => 'AC VIP Lounge • Shower Suites • Live Scoreboard',
                ],
            ];
            foreach ($defaults as $d) {
                $t = new Turf();
                $t->setName($d['name']);
                $t->setZone($d['zone']);
                $t->setSport($d['sport']);
                $t->setLocation($d['location']);
                $t->setPrice($d['price']);
                $t->setRating($d['rating']);
                $t->setImage($d['image']);
                $t->setAmenities($d['amenities']);
                $t->setTimeSlots($setting->getDefaultSlots());
                $em->persist($t);
            }
            $em->flush();
        }

        return $setting;
    }

    private function handleImageUpload(?UploadedFile $file, string $fallbackUrl): string
    {
        if ($file) {
            $uploadDir = $this->getParameter('kernel.project_dir') . '/public/uploads/turfs';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }
            $ext = $file->guessExtension() ?: 'jpg';
            $filename = 'turf_' . uniqid() . '.' . $ext;
            $file->move($uploadDir, $filename);
            return '/uploads/turfs/' . $filename;
        }
        return trim($fallbackUrl) !== ''
            ? trim($fallbackUrl)
            : 'https://images.pexels.com/photos/399187/pexels-photo-399187.jpeg?auto=compress&cs=tinysrgb&w=900';
    }

    #[Route('', name: 'app_admin_dashboard')]
    public function index(
        BookingRepository $bookingRepo,
        TurfRepository $turfRepo,
        ArenaSettingRepository $settingRepo,
        EntityManagerInterface $em
    ): Response {
        $setting = $this->seedDefaultsIfEmpty($turfRepo, $settingRepo, $em);
        $bookings = $bookingRepo->findBy([], ['id' => 'DESC']);
        $turfs = $turfRepo->findBy([], ['id' => 'ASC']);

        $dirty = false;
        foreach ($bookings as $b) {
            if (in_array($b->getStatus(), ['Confirmed', null, ''], true)
                && HomeController::isSlotExpired($b->getBookingDate(), $b->getTimeslot())) {
                $b->setStatus('Closed');
                $dirty = true;
            }
        }
        if ($dirty) {
            $em->flush();
        }

        $totalRevenue = 0;
        $approvedCount = 0;
        $closedCount = 0;
        $cancelledCount = 0;

        foreach ($bookings as $b) {
            $st = $b->getStatus();
            if (!in_array($st, ['Cancelled', 'Rejected'], true)) {
                $totalRevenue += $b->getPrice();
            }
            if ($st === 'Closed') {
                $closedCount++;
            } elseif (in_array($st, ['Cancelled', 'Rejected'], true)) {
                $cancelledCount++;
            } else {
                $approvedCount++;
            }
        }

        return $this->render('admin/dashboard.html.twig', [
            'bookings' => $bookings,
            'turfs' => $turfs,
            'setting' => $setting,
            'totalRevenue' => $totalRevenue,
            'approvedCount' => $approvedCount,
            'closedCount' => $closedCount,
            'cancelledCount' => $cancelledCount,
            'turfCount' => count($turfs),
        ]);
    }

    // --- RAW PLAIN TEXT / ECHO EXPORT (NO UI/UX DESIGN) ---
    #[Route('/raw-bookings', name: 'app_admin_raw_bookings', methods: ['GET'])]
    public function rawBookings(BookingRepository $bookingRepo): Response
    {
        $bookings = $bookingRepo->findBy([], ['id' => 'DESC']);

        ob_start();
        echo "========================================\n";
        echo "PITCHPULSE - CUSTOMER BOOKING DETAILS\n";
        echo "========================================\n\n";

        if (empty($bookings)) {
            echo "No customer bookings found.\n";
        } else {
            foreach ($bookings as $b) {
                $player = $b->getUser() ? $b->getUser()->getEmail() : 'Guest';
                $payMethod = $b->getPaymentMethod() ?: 'UPI QR';
                $status = $b->getStatus() ?: 'Confirmed';

                echo "Pass ID        : #PP-" . $b->getId() . "\n";
                echo "Player         : " . $player . "\n";
                echo "Arena          : " . $b->getPitchpulse() . "\n";
                echo "Date           : " . $b->getBookingDate() . "\n";
                echo "Time Slot      : " . $b->getTimeslot() . "\n";
                echo "Payment Method : " . $payMethod . "\n";
                echo "Amount         : Rs. " . $b->getPrice() . "\n";
                echo "Status         : " . $status . "\n";
                echo "----------------------------------------\n";
            }
        }

        $plainOutput = ob_get_clean();

        return new Response($plainOutput, 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
        ]);
    }

    // --- TURF MANAGEMENT (ADD / EDIT / DELETE + IMAGE UPLOAD + SLOTS) ---
    #[Route('/turf/add', name: 'app_admin_turf_add', methods: ['POST'])]
    public function addTurf(Request $request, ArenaSettingRepository $settingRepo, EntityManagerInterface $em): Response
    {
        $setting = $settingRepo->findOneBy([]);
        /** @var UploadedFile|null $imageFile */
        $imageFile = $request->files->get('image_file');
        $imageUrl = $this->handleImageUpload($imageFile, $request->request->get('image_url', ''));

        $rawSlots = $request->request->get('time_slots', '');
        $slotsArray = array_values(array_filter(array_map('trim', explode("\n", str_replace("\r", '', $rawSlots)))));
        if (empty($slotsArray)) {
            $slotsArray = $setting ? $setting->getDefaultSlots() : ['06:00 PM - 07:00 PM', '07:00 PM - 08:00 PM'];
        }

        $turf = new Turf();
        $turf->setName($request->request->get('name'));
        $turf->setZone($request->request->get('zone', 'Main Arena'));
        $turf->setSport($request->request->get('sport', 'Football & Box Cricket'));
        $turf->setLocation($request->request->get('location', 'PitchPulse Stadium'));
        $turf->setPrice((int) $request->request->get('price', $setting ? $setting->getDefaultPrice() : 800));
        $turf->setRating($request->request->get('rating', '4.9'));
        $turf->setAmenities($request->request->get('amenities', 'Floodlights • Parking • Drinking Water'));
        $turf->setImage($imageUrl);
        $turf->setTimeSlots($slotsArray);

        $em->persist($turf);
        $em->flush();

        $this->addFlash('success', "New Turf '{$turf->getName()}' added with image & time slots!");
        return $this->redirectToRoute('app_admin_dashboard');
    }

    #[Route('/turf/{id}/edit', name: 'app_admin_turf_edit', methods: ['POST'])]
    public function editTurf(Turf $turf, Request $request, EntityManagerInterface $em): Response
    {
        /** @var UploadedFile|null $imageFile */
        $imageFile = $request->files->get('image_file');
        $imageUrl = $this->handleImageUpload($imageFile, $request->request->get('image_url', $turf->getImage()));

        $rawSlots = $request->request->get('time_slots', '');
        $slotsArray = array_values(array_filter(array_map('trim', explode("\n", str_replace("\r", '', $rawSlots)))));

        $turf->setName($request->request->get('name'));
        $turf->setZone($request->request->get('zone'));
        $turf->setSport($request->request->get('sport'));
        $turf->setLocation($request->request->get('location'));
        $turf->setPrice((int) $request->request->get('price'));
        $turf->setRating($request->request->get('rating'));
        $turf->setAmenities($request->request->get('amenities'));
        $turf->setImage($imageUrl);
        if (!empty($slotsArray)) {
            $turf->setTimeSlots($slotsArray);
        }

        $em->flush();
        $this->addFlash('success', "Turf '{$turf->getName()}' updated successfully!");
        return $this->redirectToRoute('app_admin_dashboard');
    }

    #[Route('/turf/{id}/delete', name: 'app_admin_turf_delete', methods: ['POST'])]
    public function deleteTurf(Turf $turf, EntityManagerInterface $em): Response
    {
        $name = $turf->getName();
        $em->remove($turf);
        $em->flush();
        $this->addFlash('success', "Turf '$name' deleted from arena.");
        return $this->redirectToRoute('app_admin_dashboard');
    }

    // --- BOOKING APPROVE / REJECT / CANCEL / PENDING / EDIT / DELETE ---
    #[Route('/booking/{id}/status/{status}', name: 'app_admin_booking_status', methods: ['POST'])]
    public function updateStatus(Booking $booking, string $status, EntityManagerInterface $em): Response
    {
        $allowed = ['Pending', 'Approved', 'Confirmed', 'Rejected', 'Cancelled', 'Closed'];
        if (in_array($status, $allowed, true)) {
            $booking->setStatus($status);
            $em->flush();
            $this->addFlash('success', "Booking #PP-{$booking->getId()} marked as $status.");
        }
        return $this->redirectToRoute('app_admin_dashboard');
    }

    #[Route('/booking/{id}/edit', name: 'app_admin_booking_edit', methods: ['POST'])]
    public function editBooking(Booking $booking, Request $request, EntityManagerInterface $em): Response
    {
        $booking->setPitchpulse($request->request->get('pitchpulse'));
        $booking->setBookingDate($request->request->get('booking_date'));
        $booking->setTimeslot($request->request->get('timeslot'));
        $booking->setPrice((int) $request->request->get('price'));
        $booking->setStatus($request->request->get('status'));

        $em->flush();
        $this->addFlash('success', "Booking #PP-{$booking->getId()} updated to '{$booking->getStatus()}'!");
        return $this->redirectToRoute('app_admin_dashboard');
    }

    #[Route('/booking/{id}/delete', name: 'app_admin_booking_delete', methods: ['POST'])]
    public function deleteBooking(Booking $booking, EntityManagerInterface $em): Response
    {
        $id = $booking->getId();
        $em->remove($booking);
        $em->flush();
        $this->addFlash('success', "Booking #PP-$id permanently deleted.");
        return $this->redirectToRoute('app_admin_dashboard');
    }

    // --- GLOBAL SETTINGS (PRICING, OPENING HOURS, FACILITIES) ---
    #[Route('/settings/save', name: 'app_admin_settings_save', methods: ['POST'])]
    public function saveSettings(
        Request $request,
        ArenaSettingRepository $settingRepo,
        TurfRepository $turfRepo,
        EntityManagerInterface $em
    ): Response {
        $setting = $settingRepo->findOneBy([]) ?? new ArenaSetting();
        $setting->setDefaultPrice((int) $request->request->get('default_price', 800));
        $setting->setOpeningHours($request->request->get('opening_hours', '06:00 AM - 11:00 PM'));
        $setting->setFacilities($request->request->get('facilities', ''));

        $rawSlots = $request->request->get('default_slots', '');
        $slotsArray = array_values(array_filter(array_map('trim', explode("\n", str_replace("\r", '', $rawSlots)))));
        if (!empty($slotsArray)) {
            $setting->setDefaultSlots($slotsArray);
        }

        $em->persist($setting);

        if ($request->request->get('apply_to_all') === '1') {
            foreach ($turfRepo->findAll() as $turf) {
                $turf->setAmenities($setting->getFacilities());
                if (!empty($slotsArray)) {
                    $turf->setTimeSlots($slotsArray);
                }
            }
        }

        $em->flush();
        $this->addFlash('success', 'Arena Global Settings (Pricing, Opening Hours & Facilities) updated!');
        return $this->redirectToRoute('app_admin_dashboard');
    }
}