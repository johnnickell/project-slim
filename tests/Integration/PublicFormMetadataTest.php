<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Adapter\Http\Account\AccountTransport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Slim\Factory\AppFactory;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Psr7\Factory\ServerRequestFactory;

/**
 * Class PublicFormMetadataTest
 */
final class PublicFormMetadataTest extends TestCase
{
    private const string ORIGIN = 'https://forms.example.test';

    /**
     * Serves the generated schema through the existing JSend API without exposing private fields
     *
     * @phpstan-param list<string> $fields
     */
    #[DataProvider('publicForms')]
    public function testServesPublicFormMetadata(string $form, array $fields): void
    {
        $response = $this->requestForm($form);
        $payload = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame('success', $payload['status']);
        self::assertSame(1, $payload['data']['schema_version']);
        self::assertSame($form, $payload['data']['form_name']);
        self::assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $payload['data']['revision']);
        self::assertSame($fields, array_keys($payload['data']['fields']));
        foreach ($payload['data']['fields'] as $field) {
            self::assertNotContains('Match', array_column($field['rules'], 'type'));
        }
    }

    /**
     * Supplies the existing browser forms and their public fields
     *
     * @return iterable<string, array{string, list<string>}>
     */
    public static function publicForms(): iterable
    {
        yield 'login' => ['login', ['email', 'password']];
        yield 'activation' => ['invitation_activation', ['password', 'password_confirmation']];
        yield 'request reset' => ['password_reset_request', ['email']];
        yield 'complete reset' => ['password_reset_completion', ['password', 'password_confirmation']];
        yield 'change password' => ['password_change', ['current_password', 'password', 'password_confirmation']];
    }

    /**
     * Keeps unnamed validation declarations off the public route
     */
    public function testInternalSessionSchemaReturnsNotFound(): void
    {
        self::assertSame(404, $this->requestForm('session')->getStatusCode());
    }

    /**
     * Exercises the real route and response middleware with synthetic HTTPS transport
     */
    private function requestForm(string $form): ResponseInterface
    {
        $root = dirname(__DIR__, 2);
        $container = require $root.'/config/services.php';
        $container->set(AccountTransport::class, static fn (): AccountTransport => new AccountTransport(
            static fn (): string => self::ORIGIN,
            static fn (): array => []
        ));
        $app = AppFactory::create(new ResponseFactory(), $container);
        require $root.'/config/routes.php';
        require $root.'/config/middleware.php';

        return $app->handle(new ServerRequestFactory()->createServerRequest(
            'GET',
            self::ORIGIN.'/api/v1/validations/'.$form,
            ['HTTPS' => 'on']
        ));
    }
}
