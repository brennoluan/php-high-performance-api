<?php

declare(strict_types=1);

namespace Tests\Unit\Application;

use App\Application\Actions\BenchmarkJsonAction;
use App\Application\Validators\RequestValidator;
use App\Core\Exceptions\UnauthorizedException;
use App\Core\Exceptions\ValidationException;
use App\Domain\Enums\UserRole;
use App\Domain\ValueObjects\Email;
use App\Domain\ValueObjects\Money;
use App\Domain\ValueObjects\Pagination;
use App\Infrastructure\Security\JwtTokenService;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ApplicationLayerTest extends TestCase
{
    public function testRequestValidatorAcceptsValidPayloadsAndRejectsInvalidOnes(): void
    {
        $validator = new RequestValidator();

        $userDto = $validator->validateCreateUser([
            'name' => 'Jane Staff',
            'email' => 'JANE@Example.com',
            'password' => 'StrongPass123!',
            'role' => 'admin',
        ]);

        self::assertSame('Jane Staff', $userDto->name);
        self::assertSame('jane@example.com', $userDto->email->value);
        self::assertSame(UserRole::ADMIN, $userDto->role);

        $productDto = $validator->validateCreateProduct([
            'sku' => 'sku-999',
            'name' => 'NVMe SSD',
            'description' => 'Fast storage',
            'price_cents' => 14999,
            'stock' => 25,
            'category' => 'storage',
        ]);

        self::assertSame('SKU-999', $productDto->sku);
        self::assertSame('149.99', $productDto->price->formatted());

        $this->expectException(ValidationException::class);
        $validator->validateCreateUser(['name' => 'A', 'email' => 'bad', 'password' => '123']);
    }

    public function testJwtIssueVerifyAndRejectTamperedOrExpiredTokens(): void
    {
        $jwt = new JwtTokenService('super-secret-jwt-key-with-plenty-of-entropy');

        $token = $jwt->issue(42, 'alice@example.com', UserRole::ADMIN, 300);
        $ctx = $jwt->verify($token);

        self::assertSame(42, $ctx->userId);
        self::assertSame('alice@example.com', $ctx->email);
        self::assertSame(UserRole::ADMIN, $ctx->role);

        $tamperedRejected = false;
        try {
            $jwt->verify($token . 'tampered');
        } catch (UnauthorizedException) {
            $tamperedRejected = true;
        }
        self::assertTrue($tamperedRejected);

        $expired = $jwt->issue(42, 'alice@example.com', UserRole::USER, -10);
        $this->expectException(UnauthorizedException::class);
        $jwt->verify($expired);
    }

    public function testValueObjectsAndBenchmarkJsonAction(): void
    {
        $email = new Email('  User@Domain.COM ');
        self::assertSame('user@domain.com', $email->value);

        $money = new Money(2599);
        self::assertSame('25.99', $money->formatted());

        $pagination = new Pagination(page: 3, perPage: 25);
        self::assertSame(50, $pagination->offset);
        self::assertSame(4, $pagination->meta(95)['total_pages']);

        $bench = (new BenchmarkJsonAction())->execute(10);
        self::assertSame(10, $bench['count']);
        self::assertIsArray($bench['items']);
        self::assertCount(10, $bench['items']);

        $this->expectException(InvalidArgumentException::class);
        new Email('not-an-email');
    }
}
