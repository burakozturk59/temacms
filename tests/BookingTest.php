<?php
/** Booking settings for tests: Mon–Sat 10:00–13:00, 60 min slots, capacity 1, no notice limit. */
function booking_setup(array $over = []): void
{
    test_db();
    foreach ($over + ['booking_manage' => '1', 'booking_days' => '1,2,3,4,5,6', 'booking_open' => '10:00', 'booking_close' => '13:00',
        'booking_slot' => '60', 'booking_capacity' => '1', 'booking_notice' => '0', 'booking_max_days' => '60', 'booking_closed_dates' => '',
        'booking_auto_confirm' => '0'] as $k => $v) {
        Settings::set($k, $v);
    }
}

/** Next date (Y-m-d) after today with the given ISO weekday (1 = Monday). */
function next_weekday(int $n): string
{
    $d = new DateTime('tomorrow');
    while ((int)$d->format('N') !== $n) {
        $d->modify('+1 day');
    }
    return $d->format('Y-m-d');
}

function booking_row(string $date, string $time, array $extra = []): array
{
    return $extra + ['name' => 'Deniz', 'phone' => '05325550000', 'email' => 'deniz@example.test', 'service' => 'İsveç masajı', 'date' => $date, 'time' => $time];
}

return [
    'slots_for_open_day' => function () {
        booking_setup();
        eq(['10:00', '11:00', '12:00'], array_column(Booking::slots(next_weekday(2)), 'time'));
    },
    'closed_weekday_has_no_slots' => fn() => (booking_setup() ?? true) && eq([], Booking::slots(next_weekday(7))),
    'closed_date_has_no_slots' => function () {
        $d = next_weekday(3);
        booking_setup(['booking_closed_dates' => "2026-01-01\n$d"]);
        eq([], Booking::slots($d));
    },
    'past_and_far_dates_have_no_slots' => function () {
        booking_setup(['booking_max_days' => '7']);
        eq([], Booking::slots(date('Y-m-d', strtotime('-1 day'))));
        eq([], Booking::slots(date('Y-m-d', strtotime('+30 days'))));
    },
    'notice_hides_near_slots' => function () {
        booking_setup(['booking_days' => '1,2,3,4,5,6,7', 'booking_open' => '00:00', 'booking_close' => '23:59', 'booking_slot' => '60', 'booking_notice' => '3']);
        $now = strtotime(date('Y-m-d') . ' 10:20');
        $times = array_column(array_filter(Booking::slots(date('Y-m-d', $now), $now), fn($s) => $s['available']), 'time');
        eq('14:00', $times[0] ?? null);
    },
    'booked_slot_becomes_unavailable' => function () {
        booking_setup();
        $d = next_weekday(2);
        $id = Booking::create(booking_row($d, '11:00'));
        ok($id > 0);
        ok(!Booking::isAvailable($d, '11:00'));
        ok(Booking::isAvailable($d, '10:00'));
        $s = array_column(Booking::slots($d), 'available', 'time');
        eq(false, $s['11:00']);
    },
    'double_booking_rejected' => function () {
        booking_setup();
        $d = next_weekday(2);
        Booking::create(booking_row($d, '11:00'));
        $ex = throws(fn() => Booking::create(booking_row($d, '11:00', ['name' => 'Başka'])), RuntimeException::class);
        ok(str_contains($ex->getMessage(), 'dolu'), $ex->getMessage());
    },
    'capacity_allows_parallel' => function () {
        booking_setup(['booking_capacity' => '2']);
        $d = next_weekday(2);
        Booking::create(booking_row($d, '11:00'));
        Booking::create(booking_row($d, '11:00', ['name' => 'İkinci']));
        throws(fn() => Booking::create(booking_row($d, '11:00', ['name' => 'Üçüncü'])), RuntimeException::class);
    },
    'off_grid_time_rejected' => function () {
        booking_setup();
        throws(fn() => Booking::create(booking_row(next_weekday(2), '10:15')), RuntimeException::class);
        throws(fn() => Booking::create(booking_row(next_weekday(7), '10:00')), RuntimeException::class);
    },
    'cancel_frees_slot_and_status_flow' => function () {
        booking_setup();
        $d = next_weekday(2);
        $id = Booking::create(booking_row($d, '11:00'));
        eq('pending', DB::value('SELECT status FROM {bookings} WHERE id = ?', [$id]));
        Booking::setStatus($id, 'confirmed');
        eq('confirmed', DB::value('SELECT status FROM {bookings} WHERE id = ?', [$id]));
        Booking::setStatus($id, 'cancelled');
        ok(Booking::isAvailable($d, '11:00'));
        throws(fn() => Booking::setStatus($id, 'uydurma'), InvalidArgumentException::class);
    },
    'auto_confirm' => function () {
        booking_setup(['booking_auto_confirm' => '1']);
        $id = Booking::create(booking_row(next_weekday(2), '10:00'));
        eq('confirmed', DB::value('SELECT status FROM {bookings} WHERE id = ?', [$id]));
    },
    'reservation_guests_stored' => function () {
        booking_setup();
        $id = Booking::create(booking_row(next_weekday(2), '12:00', ['guests' => 4]));
        eq(4, (int)DB::value('SELECT guests FROM {bookings} WHERE id = ?', [$id]));
    },
    'manage_off_skips_checks' => function () {
        booking_setup(['booking_manage' => '0']);
        ok(Booking::isAvailable(next_weekday(7), '03:17'), 'yönetim kapalıyken eski davranış: her saat kabul');
    },
    'upcoming_lists_by_date' => function () {
        booking_setup();
        $d1 = next_weekday(2);
        $d2 = next_weekday(3);
        Booking::create(booking_row($d2, '10:00', ['name' => 'B']));
        Booking::create(booking_row($d1, '12:00', ['name' => 'A']));
        $c = Booking::create(booking_row($d1, '10:00', ['name' => 'İptal']));
        Booking::setStatus($c, 'cancelled');
        eq(['A', 'B'], array_column(Booking::upcoming(), 'name'));
        eq(['İptal', 'A', 'B'], array_column(Booking::upcoming(null, true), 'name'));
    },
    'day_switches_override_list' => function () {
        booking_setup();
        for ($d = 1; $d <= 7; $d++) {
            Settings::set('booking_day_' . $d, $d === 7 ? '1' : '0');
        }
        eq([], Booking::slots(next_weekday(2)));
        eq(3, count(Booking::slots(next_weekday(7))));
    },
    'demo_carries_booking_settings' => function () {
        test_db();
        $slug = test_theme(['settings' => ['booking_open' => '12:00', 'booking_slot' => '30', 'booking_day_1' => '0'], 'pages' => [['title' => 'Ana', 'slug' => 'ana', 'is_home' => true, 'sections' => []]]]);
        (new Importer($slug, false))->run(true);
        eq('12:00', Settings::get('booking_open'));
        eq('0', Settings::get('booking_day_1'));
    },
];
