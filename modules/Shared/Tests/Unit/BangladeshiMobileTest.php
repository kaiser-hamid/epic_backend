<?php

use Modules\Shared\Support\Validation\BangladeshiMobile;

/**
 * @return list<string>
 */
function mobileErrors(mixed $phone): array
{
    $errors = [];
    (new BangladeshiMobile)->validate('phone', $phone, function (string $message) use (&$errors): void {
        $errors[] = $message;
    });

    return $errors;
}

it('accepts 11 digits starting with 01 and an operator digit 3 to 9', function (string $phone) {
    expect(mobileErrors($phone))->toBe([]);
})->with(['01312345678', '01712345678', '01912345678']);

it('rejects anything else with the message the counter sees', function (mixed $phone) {
    expect(mobileErrors($phone))->toBe(['Enter an 11-digit mobile number starting with 013 to 019.']);
})->with([
    'operator digit 0' => '01012345678',
    'operator digit 1' => '01112345678',
    'operator digit 2' => '01212345678',
    'ten digits' => '0171234567',
    'twelve digits' => '017123456789',
    'not 01' => '02712345678',
    'country code' => '+8801712345678',
    'spaces' => '017 1234 5678',
    'letters' => '0171234567a',
    'a number, not a string' => 1712345678,
]);
