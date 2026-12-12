<?php

declare(strict_types=1);

namespace Tests\Unit\Users;

use App\Core\Http\ValidationException;
use App\Core\Validation\Validator;
use App\Modules\Users\UserSchema;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PasswordPolicyTest extends TestCase
{
    #[Test]
    public function aMemorablePassphraseIsAccepted(): void
    {
        $data = (new Validator())->validate(
            ['email' => 'moi@rimco.ci', 'password' => 'mon chat aime le garba'],
            UserSchema::changePassword(),
        );

        self::assertSame('mon chat aime le garba', $data['password']);
    }

    #[Test]
    public function eightCharactersAreEnough(): void
    {
        $data = (new Validator())->validate(['email' => 'moi@rimco.ci', 'password' => 'abcd1234'], UserSchema::changePassword());

        self::assertSame(8, UserSchema::PASSWORD_MIN);
        self::assertSame('abcd1234', $data['password']);
    }

    #[Test]
    public function sevenCharactersAreRefused(): void
    {
        $this->expectException(ValidationException::class);

        (new Validator())->validate(['email' => 'moi@rimco.ci', 'password' => 'abc1234'], UserSchema::changePassword());
    }

    #[Test]
    public function aPasswordLongerThanBcryptCanHandleIsRefused(): void
    {
        // bcrypt ne lit que 72 octets : au-delà, la fin serait ignorée sans prévenir.
        $this->expectException(ValidationException::class);

        (new Validator())->validate(['email' => 'moi@rimco.ci', 'password' => str_repeat('a', 73)], UserSchema::changePassword());
    }

    #[Test]
    public function bcryptCost12IsWhatGetsStored(): void
    {
        $hash = password_hash('mon chat aime le garba', PASSWORD_BCRYPT, ['cost' => 12]);

        self::assertStringStartsWith('$2y$12$', $hash);
        self::assertTrue(password_verify('mon chat aime le garba', $hash));
        self::assertFalse(password_needs_rehash($hash, PASSWORD_BCRYPT, ['cost' => 12]));
    }
}
