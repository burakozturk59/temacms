<?php
declare(strict_types=1);

/**
 * Appointments and reservations from the contact section: opening days and hours, slot length, how many bookings
 * fit in one slot, minimum notice and closed dates come from Ayarlar → Randevu. A booking takes one slot.
 * With "booking_manage" off the old behaviour stays: any date and time is accepted and only a message is stored.
 */
final class Booking
{
    public const STATUSES = ['pending', 'confirmed', 'cancelled'];

    public static function managed(): bool
    {
        return (string)setting('booking_manage', '1') === '1';
    }

    /** @return array{days: list<int>, open: string, close: string, slot: int, capacity: int, notice: int, max_days: int, closed: list<string>, auto: bool} */
    public static function config(): array
    {
        $time = fn($v, $d) => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string)$v) ? (string)$v : $d;
        return [
            'days' => self::days(),
            'open' => $time(setting('booking_open', '09:00'), '09:00'),
            'close' => $time(setting('booking_close', '19:00'), '19:00'),
            'slot' => max(10, min(240, (int)setting('booking_slot', '30'))),
            'capacity' => max(1, min(50, (int)setting('booking_capacity', '1'))),
            'notice' => max(0, min(168, (int)setting('booking_notice', '2'))),
            'max_days' => max(1, min(365, (int)setting('booking_max_days', '60'))),
            'closed' => array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', (string)setting('booking_closed_dates', '')) ?: []), fn($d) => (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $d))),
            'auto' => (string)setting('booking_auto_confirm', '0') === '1',
        ];
    }

    /** Open weekdays (1 = Monday): the per-day switches from Ayarlar → Randevu, else the booking_days list. */
    private static function days(): array
    {
        $switches = [];
        $any = false;
        for ($d = 1; $d <= 7; $d++) {
            $v = setting('booking_day_' . $d, null);
            if ($v !== null && $v !== '') {
                $any = true;
                if ((string)$v === '1') {
                    $switches[] = $d;
                }
            }
        }
        if ($any) {
            return $switches;
        }
        return array_values(array_filter(array_map('intval', explode(',', (string)setting('booking_days', '1,2,3,4,5,6'))), fn($d) => $d >= 1 && $d <= 7));
    }

    /**
     * Bookable times of a day, each with whether a place is left. An empty list means the day is closed.
     * @return list<array{time: string, available: bool}>
     */
    public static function slots(string $date, ?int $now = null): array
    {
        $now ??= time();
        $c = self::config();
        $d = DateTime::createFromFormat('!Y-m-d', $date);
        if (!$d || $d->format('Y-m-d') !== $date || $date < date('Y-m-d', $now)
            || $date > date('Y-m-d', strtotime('+' . $c['max_days'] . ' days', $now))
            || !in_array((int)$d->format('N'), $c['days'], true) || in_array($date, $c['closed'], true)) {
            return [];
        }
        $taken = [];
        foreach (DB::all("SELECT time, COUNT(*) AS n FROM {bookings} WHERE date = ? AND status <> 'cancelled' GROUP BY time", [$date]) as $r) {
            $taken[$r['time']] = (int)$r['n'];
        }
        $out = [];
        $start = strtotime("$date {$c['open']}");
        $end = strtotime("$date {$c['close']}");
        if ($end <= $start) {
            $end = strtotime("$date 23:59:59") + 1; // closing at 00:00 (or after midnight) means open until the end of the day
        }
        for ($t = $start; $t + $c['slot'] * 60 <= $end; $t += $c['slot'] * 60) {
            $hm = date('H:i', $t);
            $out[] = ['time' => $hm, 'available' => $t >= $now + $c['notice'] * 3600 && ($taken[$hm] ?? 0) < $c['capacity']];
        }
        return $out;
    }

    public static function isAvailable(string $date, string $time): bool
    {
        if (!self::managed()) {
            return true;
        }
        foreach (self::slots($date) as $s) {
            if ($s['time'] === $time) {
                return $s['available'];
            }
        }
        return false;
    }

    /**
     * Stores a booking after checking the slot again inside a transaction (two visitors cannot take the last place).
     * @param array{name: string, phone?: ?string, email?: ?string, service?: ?string, date: string, time: string, guests?: ?int, note?: ?string, message_id?: ?int} $b
     */
    public static function create(array $b, bool $ownTransaction = true): int
    {
        $name = mb_substr(trim((string)($b['name'] ?? '')), 0, 150);
        $date = (string)($b['date'] ?? '');
        $time = (string)($b['time'] ?? '');
        if ($name === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
            throw new RuntimeException('Randevu bilgileri eksik.');
        }
        $row = [
            'name' => $name, 'phone' => isset($b['phone']) ? mb_substr((string)$b['phone'], 0, 50) : null,
            'email' => isset($b['email']) ? mb_substr((string)$b['email'], 0, 190) : null,
            'service' => isset($b['service']) && $b['service'] !== '' ? mb_substr((string)$b['service'], 0, 200) : null,
            'date' => $date, 'time' => $time, 'guests' => isset($b['guests']) ? max(0, min(999, (int)$b['guests'])) : null,
            'note' => isset($b['note']) && $b['note'] !== '' ? mb_substr((string)$b['note'], 0, 5000) : null,
            'message_id' => $b['message_id'] ?? null, 'ip' => isset($b['ip']) ? mb_substr((string)$b['ip'], 0, 45) : null,
        ];
        for ($attempt = 1; ; $attempt++) {
            try {
                return self::insert($row, $ownTransaction);
            } catch (PDOException $ex) {
                // two visitors racing for the last place: InnoDB picks one as deadlock victim; try once more, then say it is taken
                $deadlock = in_array((string)($ex->errorInfo[1] ?? ''), ['1213', '1205'], true) || $ex->getCode() === '40001';
                if ($deadlock && $ownTransaction && $attempt === 1) {
                    continue;
                }
                throw new RuntimeException('Bu saat az önce doldu ya da kaydedilemedi. Lütfen başka bir saat seçin.');
            }
        }
    }

    private static function insert(array $row, bool $ownTransaction): int
    {
        $pdo = DB::pdo();
        if ($ownTransaction) {
            $pdo->beginTransaction();
        }
        try {
            if (self::managed()) {
                // lock the slot's rows so a parallel request waits for this one
                $n = (int)DB::value("SELECT COUNT(*) FROM {bookings} WHERE date = ? AND time = ? AND status <> 'cancelled' FOR UPDATE", [$row['date'], $row['time']]);
                if ($n >= self::config()['capacity'] || !self::isAvailable($row['date'], $row['time'])) {
                    throw new RuntimeException('Bu saat dolu ya da randevuya kapalı. Lütfen başka bir saat seçin.');
                }
            }
            $now = date('Y-m-d H:i:s');
            $id = DB::insert('bookings', $row + [
                'status' => self::managed() && self::config()['auto'] ? 'confirmed' : 'pending', 'created_at' => $now, 'updated_at' => $now,
            ]);
            if ($ownTransaction) {
                $pdo->commit();
            }
            return $id;
        } catch (Throwable $ex) {
            if ($ownTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $ex;
        }
    }

    public static function setStatus(int $id, string $status): void
    {
        if (!in_array($status, self::STATUSES, true)) {
            throw new InvalidArgumentException('Geçersiz durum.');
        }
        DB::update('bookings', ['status' => $status, 'updated_at' => date('Y-m-d H:i:s')], ['id' => $id]);
    }

    public static function find(int $id): ?array
    {
        return DB::one('SELECT * FROM {bookings} WHERE id = ?', [$id]);
    }

    /** Bookings from today on, earliest first. */
    public static function upcoming(?string $status = null, bool $withCancelled = false, int $limit = 300): array
    {
        $where = 'date >= ?';
        $args = [date('Y-m-d')];
        if ($status !== null && in_array($status, self::STATUSES, true)) {
            $where .= ' AND status = ?';
            $args[] = $status;
        } elseif (!$withCancelled) {
            $where .= " AND status <> 'cancelled'";
        }
        return DB::all("SELECT * FROM {bookings} WHERE $where ORDER BY date, time, id LIMIT " . max(1, min(1000, $limit)), $args);
    }

    public static function pendingCount(): int
    {
        return (int)DB::value("SELECT COUNT(*) FROM {bookings} WHERE status = 'pending' AND date >= ?", [date('Y-m-d')]);
    }

    /** Readable date: 21 Ekim 2026 Salı */
    public static function longDate(string $date): string
    {
        static $m = ['', 'Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran', 'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık'];
        static $w = ['', 'Pazartesi', 'Salı', 'Çarşamba', 'Perşembe', 'Cuma', 'Cumartesi', 'Pazar'];
        $t = strtotime($date);
        return $t ? (int)date('j', $t) . ' ' . $m[(int)date('n', $t)] . ' ' . date('Y', $t) . ' ' . $w[(int)date('N', $t)] : $date;
    }
}
