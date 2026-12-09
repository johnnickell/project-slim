<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Http;

use App\Adapter\Http\Catalog\CatalogInput;
use Fight\Common\Adapter\Http\Error\SafeHttpFailure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ServerRequestFactory;

/**
 * Class CatalogInputTest
 */
final class CatalogInputTest extends TestCase
{
    /**
     * Maps only supported paging and ordering terms
     */
    #[DataProvider('validPages')]
    public function testCanonicalPaging(string $query, int $page, int $size, string $sort, string $direction): void
    {
        $input = CatalogInput::pagination(new ServerRequestFactory()->createServerRequest('GET', '/api/v1/roles'.$query));

        self::assertSame([$page, $size, [$sort => $direction]], [$input->page(), $input->perPage(), $input->orderings()]);
    }

    /**
     * Supplies default and maximum supported page sizes
     *
     * @return iterable<string, array{string, int, int, string, string}>
     */
    public static function validPages(): iterable
    {
        yield 'defaults' => ['', 1, 25, 'Name', 'ASC'];
        yield 'maximum' => ['?page=1000&per_page=100&sort=Created&order=desc', 1000, 100, 'Created', 'DESC'];
    }

    /**
     * Rejects unknown, ambiguous or out-of-bounds input
     */
    #[DataProvider('invalidPages')]
    public function testRejectsUnsupportedPaging(string $query): void
    {
        $this->expectException(SafeHttpFailure::class);

        CatalogInput::pagination(new ServerRequestFactory()->createServerRequest('GET', '/api/v1/roles?'.$query));
    }

    /**
     * Supplies unsupported query fields and values
     *
     * @return iterable<string, array{string}>
     */
    public static function invalidPages(): iterable
    {
        yield 'repeated field' => ['page=1&page=2'];
        yield 'zero' => ['page=0'];
        yield 'out of range page' => ['page=1001'];
        yield 'out of range page size' => ['per_page=101'];
        yield 'noncanonical number' => ['per_page=01'];
        yield 'unknown sort' => ['sort=Tier'];
        yield 'unknown order' => ['order=ASC'];
        yield 'search' => ['search=alpha'];
        yield 'filter' => ['filter=managed'];
    }
}
