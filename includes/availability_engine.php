<?php
// Back-compat wrapper — prefer includes/booking_helpers.php in new code
require_once __DIR__ . '/booking_helpers.php';

function timeToMinutes($time) {
    return tb_time_to_minutes($time);
}

function minutesToTime($mins) {
    return tb_minutes_to_time($mins);
}

function getUserAvailability($conn, $user_id, $role, $week_start, $week_end) {
    // week_end kept for signature compatibility; matching is by week_start
    return tb_fetch_availability_map($conn, $user_id, $week_start);
}

function generateOverlappingOneHourSlots($tutorSlots, $tuteeSlots) {
    return tb_generate_overlapping_one_hour_slots($tutorSlots, $tuteeSlots);
}
