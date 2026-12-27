<?php
return [
    'require_verified_email'=>(bool)env('PORTAL_REQUIRE_VERIFIED_EMAIL',false),
    // Launch offer: the first N workspaces whose owner verifies their email get the plan free for M months.
    'launch_offer'=>[
        'enabled'=>(bool)env('OUTRAQ_LAUNCH_OFFER',true),
        'cap'=>(int)env('OUTRAQ_LAUNCH_OFFER_CAP',100),
        'months'=>(int)env('OUTRAQ_LAUNCH_OFFER_MONTHS',6),
        'plan'=>'team',
    ],
];
