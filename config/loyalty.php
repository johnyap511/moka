<?php

/*
 * Guest loyalty card, test version (Sam, 29 Nov 2026). Guide: docs/LOYALTY.md.
 * The card is switched on and off on the Loyalty page (kept in app_settings), not here.
 */
return [
    'need'             => 5,     // stamps for one free night
    'max_stay_nights'  => 6,     // daily stays only: 1 to 6 nights
    'head_start_max'   => 4,     // nights from before the card was made count up to this many
    'look_back_months' => 12,    // how far back the head start reads
    'use_within_months' => 6,    // a free night must be used within this many months of being earned
    'max_cards'        => (int) env('MOKA_LOYALTY_MAX_CARDS', 30),   // the test: no more open cards than this
    'test_invites'     => 30,    // how many guests the draw invites
    'test_nights'      => [3, 4], // who is eligible for the draw: this many direct nights in the look-back
    'sst'              => 0.08,  // shown beside the cost for Finance; whether MOKA bears it is Finance's call

    // The button on the guest's card, and the same link in the staff message.
    'whatsapp' => env('MOKA_LOYALTY_WHATSAPP', 'https://wa.me/message/GJMYMABOT7CSG1'),

    /*
     * Peak nights: a free night cannot be used on these (stamps are still earned on them).
     * The same list as the MOKABACK offer, approved 29 Nov 2026. Each row is first night,
     * last night, reason. The Islamic holidays and Deepavali are provisional: update when announced.
     */
    'peak' => [
        ['2026-12-24', '2027-01-02', 'Christmas and New Year'],
        ['2027-01-21', '2027-01-23', 'Thaipusam'],
        ['2027-01-30', '2027-02-01', 'Federal Territory Day'],
        ['2027-02-05', '2027-02-08', 'Chinese New Year'],
        ['2027-02-23', '2027-02-24', 'Nuzul Al-Quran'],
        ['2027-03-09', '2027-03-13', 'Hari Raya Aidilfitri'],
        ['2027-04-30', '2027-05-01', 'Labour Day'],
        ['2027-05-15', '2027-05-17', 'Hari Raya Haji'],
        ['2027-05-19', '2027-05-22', 'Wesak Day'],
        ['2027-06-05', '2027-06-07', 'Awal Muharram and the Agong\'s Birthday'],
        ['2027-08-14', '2027-08-15', 'Maulidur Rasul'],
        ['2027-08-28', '2027-08-31', 'National Day'],
        ['2027-09-15', '2027-09-18', 'Malaysia Day'],
        ['2027-10-28', '2027-10-30', 'Deepavali'],
        ['2027-12-24', '2027-12-31', 'Christmas and New Year'],
    ],
];
