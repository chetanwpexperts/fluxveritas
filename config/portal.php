<?php
return [
    'require_verified_email'=>(bool)env('PORTAL_REQUIRE_VERIFIED_EMAIL',false),
    // Check that an email domain can receive mail (DNS). On by default in production only.
    'email_dns_check'=>(bool)env('PORTAL_EMAIL_DNS_CHECK',env('APP_ENV')==='production'),
    // Launch offer: the first N workspaces whose owner verifies their email get the plan free for M months.
    'launch_offer'=>[
        'enabled'=>(bool)env('OUTRAQ_LAUNCH_OFFER',true),
        'cap'=>(int)env('OUTRAQ_LAUNCH_OFFER_CAP',100),
        'months'=>(int)env('OUTRAQ_LAUNCH_OFFER_MONTHS',6),
        'plan'=>'team',
    ],
];
