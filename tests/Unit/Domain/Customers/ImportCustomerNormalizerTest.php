<?php

namespace Tests\Unit\Domain\Customers;

use App\Domain\Customers\ImportCustomerNormalizer;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ImportCustomerNormalizerTest extends TestCase
{
    public static function cases(): array
    {
        return [
            '255' => [['name' => str_repeat('á', 255)], [], '11999998888', null],
            '256' => [['name' => str_repeat('á', 256)], ['name' => 'invalid_name'], '11999998888', null],
            'empty name' => [['name' => ' '], ['name' => 'invalid_name'], '11999998888', null],
            'ten digits' => [['phone' => '(11) 3333-4444'], [], '1133334444', null],
            'prefix twelve' => [['phone' => '+55 (11) 3333-4444'], [], '1133334444', null],
            'prefix thirteen' => [['phone' => '+55 (11) 99999-8888'], [], '11999998888', null],
            'short phone' => [['phone' => '123456789'], ['phone' => 'invalid_phone'], '123456789', null],
            'long phone' => [['phone' => '9911999998888'], ['phone' => 'invalid_phone'], '9911999998888', null],
            'eleven starts 55' => [['phone' => '55999998888'], [], '55999998888', null],
            'email valid' => [['email' => 'a@example.test'], [], '11999998888', null],
            'email invalid' => [['email' => '=1+1'], ['email' => 'invalid_email'], '11999998888', null],
            'iso leap' => [['birth_date' => '2000-02-29'], [], '11999998888', '2000-02-29'],
            'br leap' => [['birth_date' => '29/02/2000'], [], '11999998888', '2000-02-29'],
            'invalid date' => [['birth_date' => '29/02/2001'], ['birth_date' => 'invalid_birth_date'], '11999998888', null],
            'serial rejected' => [['birth_date' => '36585'], ['birth_date' => 'invalid_birth_date'], '11999998888', null],
            'native excel' => [['birth_date' => new DateTimeImmutable('2000-02-29')], [], '11999998888', '2000-02-29'],
            'literal formula' => [['name' => '=1+1', 'notes' => '=SUM(A1)'], [], '11999998888', null],
            'optionals blank' => [['email' => '', 'notes' => '', 'birth_date' => ''], [], '11999998888', null],
        ];
    }

    #[DataProvider('cases')]
    public function test_spec_rules(array $input, array $reasons, string $phone, ?string $birth): void
    {
        $result = (new ImportCustomerNormalizer)->normalize($input + ['name' => ' Client ', 'phone' => '11999998888']);
        $this->assertSame($reasons, $result['reasons']);
        $this->assertSame($phone, $result['key']);
        $this->assertSame($phone, $result['values']['phone']);
        $this->assertSame($birth, $result['values']['birth_date']);
        $this->assertSame(trim($input['name'] ?? 'Client'), $result['values']['name']);
        $this->assertSame(empty($input['email']) ? null : $input['email'], $result['values']['email']);
        $this->assertSame(empty($input['notes']) ? null : $input['notes'], $result['values']['notes']);
    }
}
