<?php

// Called only by the isolated CLI fixture inside its workspace transaction.
$club = \App\Models\Club::findOrFail($clubs['A']['id']);
$club->forceFill([
    'membership_requests_enabled' => true,
    'membership_payment_methods' => ['cash'],
    'membership_application_documents' => [[
        'id' => 'privacy-doc', 'type' => 'privacy', 'title' => 'Datenschutz im Testverein',
        'url' => 'https://example.test/privacy', 'is_visible' => true, 'is_required' => true,
    ]],
])->save();
$type = \App\Models\ClubMembershipType::create([
    'club_id' => $club->id, 'name' => 'Testtarif', 'slug' => 'testtarif', 'is_public' => false, 'is_active' => true,
]);
$clubs['A']['tariff'] = $type->id;
foreach (range(1, 26) as $index) {
    $label = sprintf('Laufgruppe %02d', $index);
    $person = \App\Models\User::factory()->create(['name' => $label, 'email' => "lauf-{$suffix}-{$index}@airmius.test"]);
    $club->users()->attach($person, [
        'role' => 'member', 'membership_status' => $index === 1 ? 'paused' : 'active',
        'member_number' => "NUM-{$index}", 'contribution_amount' => $index === 2 ? 29.99 : 46,
        ...($index === 2 ? [
            'joined_on' => '2026-04-04', 'membership_ends_on' => '2026-04-16',
            'contribution_interval' => 'monthly', 'contribution_next_invoice_on' => '2026-04-01',
        ] : []),
    ]);
}
\App\Models\Club::findOrFail($clubs['B']['id'])->users()->attach($clubs['A']['memberId'], [
    'role' => 'member', 'membership_status' => 'active', 'member_number' => 'ZWEITER-VEREIN',
]);
foreach (['first', 'second'] as $name) {
    $loginId = "qa-bewerbung-{$name}-{$suffix}";
    $applicant = \App\Models\User::factory()->create([
        'email' => $loginId.'@airmius.test', 'name' => 'Antrag '.$name,
        'birth_date' => '1992-02-04', 'gender' => 'male', 'country' => 'DE',
        'phone' => '+491500000001', 'city' => 'Berlin', 'street' => 'Testweg', 'house_number' => '1', 'postal_code' => '10115',
        'password' => getenv('AIRMIUS_BROWSER_QA_PASSWORD'),
    ]);
    $applicant->assignRole('player');
    $clubs['A'][$name.'Applicant'] = $loginId;
}
