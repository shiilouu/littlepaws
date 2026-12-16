<?php
// Send Reminder buttons (FR-15, FR-16) and the admin dashboard (FR-21)

// POST /api/v1/reminders/appointments  -> emails all of tomorrow's Confirmed appointments through EmailJS
route('POST', '/reminders/appointments', function () {
    need('admin');
    set_time_limit(120);
    json_out(['data' => send_appointment_reminders() + ['for_date' => date('Y-m-d', strtotime('+1 day'))]]);
});

// POST /api/v1/reminders/vaccinations  -> emails owners of vaccines due in the next 7 days
route('POST', '/reminders/vaccinations', function () {
    need('admin');
    set_time_limit(120);
    json_out(['data' => send_vaccine_reminders() + ['until' => date('Y-m-d', strtotime('+7 days'))]]);
});

// GET /api/v1/dashboard  -> today's appointments, number of Pending bookings, number of low-stock items
route('GET', '/dashboard', function () {
    need('admin');
    $today = rows(APPT_SELECT . " WHERE a.appt_date = ? AND a.status <> 'Cancelled' ORDER BY a.slot_time", [today()]);
    $items = rows('SELECT * FROM inventory_items');
    json_out(['data' => [
        'date' => today(),
        'todays_appointments' => array_map('appt_out', $today),
        'pending_bookings' => (int) row("SELECT COUNT(*) AS n FROM appointments WHERE status = 'Pending' AND appt_date >= ?", [today()])['n'],
        'low_stock_items' => count(array_filter($items, fn ($i) => (int) $i['stock'] <= (int) $i['low_stock_level'])),
        'near_expiry_items' => count(array_filter($items, fn ($i) => array_intersect(['Expires soon', 'Expired'], item_flags($i)))),
        'pending_emails' => (int) row("SELECT COUNT(*) AS n FROM email_logs WHERE status = 'pending'")['n'],
    ]]);
});
