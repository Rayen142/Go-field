<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Booking;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class SimulationController extends Controller
{
    // Konfigurasi Target Testing (Hardcode biar semua user 'menyerang' slot yang sama)
    private $targetDate = '2025-12-31';
    private $targetTime = '10:00:00';
    private $lapanganId = 1; // Pastikan lapangan ID 1 ada di database

    /**
     * VERSION A: UNSAFE (Race Condition Simulation)
     * Tidak ada mechanism locking.
     */
    public function bookUnsafe(Request $request)
    {
        // 1. Simulasi User Login (Ambil user ID acak 1-10)
        $userId = rand(1, 10); // Asumsi user ID 1-10 sudah di-seed

        // 2. CRITICAL SECTION (READ)
        // Untuk mengecek apakah slot sudah terisi
        $isBooked = Booking::where('lapangan_id', $this->lapanganId)
            ->where('date', $this->targetDate)
            ->where('start_time', $this->targetTime)
            ->exists();

        // 3. SIMULASI DELAY (Process Switching)
        // Ini mensimulasikan proses CPU yang "lambat" atau context switching OS
        // Memberi celah bagi request lain untuk masuk ke baris 'if (!$isBooked)'
        usleep(200000); // 0.2 detik delay

        // 4. CRITICAL SECTION (WRITE)
        if (!$isBooked) {
            Booking::create([
                'user_id' => $userId,
                'lapangan_id' => $this->lapanganId,
                'sport_type_id' => 1, // Asumsi ada sport type ID 1
                'payment_method_id' => 1, // Asumsi ada payment method ID 1
                'date' => $this->targetDate,
                'start_time' => $this->targetTime,
                'end_time' => '11:00:00', // 1 jam durasi
                'total_price' => 100000,
                'status' => 'confirmed',
            ]);

            return response()->json([
                'status' => 'success',
                'message' => 'Booking Berhasil (Unsafe)',
                'worker_pid' => getmypid() // Menampilkan Process ID OS
            ], 201);
        }

        return response()->json([
            'status' => 'failed',
            'message' => 'Slot Penuh!',
            'worker_pid' => getmypid()
        ], 409);
    }

    /**
     * VERSION B: SAFE (Synchronization Implementation)
     * Menggunakan Mutex Lock (Atomic Lock):/
     */
    public function bookSafe(Request $request)
    {
        $userId = rand(1, 10);
        
        // Mengunci unik untuk slot bagian ini :)
        $lockKey = "booking_lock_{$this->lapanganId}_{$this->targetDate}_{$this->targetTime}";
        
        // --- MUTEX START ---
        // Cache::lock menggunakan Redis/File Atomic Lock
        // 'block(5)' artinya thread lain akan menunggu (sleep) maksimal selama 5 detik sebelum menyerah
        $lock = Cache::lock($lockKey, 5); 

        try {
            // Coba mengambil Lock (Acquire)
            if ($lock->get()) {
                
                // 1. Cek lagi (Double check locking)
                $isBooked = Booking::where('lapangan_id', $this->lapanganId)
                    ->where('date', $this->targetDate)
                    ->where('start_time', $this->targetTime)
                    ->exists();

                // Simulasi delay tetap ada, tapi aman karena sudah di-lock
                usleep(200000); 

                if (!$isBooked) {
                    Booking::create([
                        'user_id' => $userId,
                        'lapangan_id' => $this->lapanganId,
                        'sport_type_id' => 1,
                        'payment_method_id' => 1,
                        'date' => $this->targetDate,
                        'start_time' => $this->targetTime,
                        'end_time' => '11:00:00',
                        'total_price' => 100000,
                        'status' => 'confirmed',
                    ]);

                    return response()->json([
                        'status' => 'success',
                        'message' => 'Booking Berhasil (Safe w/ Mutex)',
                        'worker_pid' => getmypid()
                    ], 201);
                }
            }
        } finally {
            // --- MUTEX END ---
            // Release Lock apapun yang terjadi
            $lock->release();
        }

        return response()->json([
            'status' => 'failed',
            'message' => 'Slot Penuh atau Lock Timeout!',
            'worker_pid' => getmypid()
        ], 409);
    }

    // Endpoint untuk Reset Data (Supaya gampang ulang test)
    public function resetSimulation()
    {
        Booking::where('date', $this->targetDate)
               ->where('start_time', $this->targetTime)
               ->delete();
               
        return response()->json(['message' => 'Simulasi Reset. Database bersih.']);
    }
}