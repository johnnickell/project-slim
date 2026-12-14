<?php

declare(strict_types=1);

namespace App\Domain\Account\User\Query;

use Fight\Common\Domain\Exception\DomainException;
use Fight\Common\Domain\Messaging\Query\Query;
use Fight\Common\Domain\Repository\Pagination;

/**
 * Class ListDirectoryUsers
 *
 * Requests a page of DirectoryUser views with the matching directory total
 */
final readonly class ListDirectoryUsers implements Query
{
    /**
     * Constructs ListDirectoryUsers
     */
    public function __construct(public Pagination $pagination)
    {
    }

    /**
     * @inheritDoc
     */
    public static function fromArray(array $data): static
    {
        $page = $data['page'] ?? null;
        $perPage = $data['per_page'] ?? null;
        $orderings = $data['orderings'] ?? null;
        if (!is_int($page) || !is_int($perPage) || !is_array($orderings)) {
            throw new DomainException('Directory paging requires integer bounds and an ordering map.');
        }

        $namedOrderings = array_filter($orderings, is_string(...), ARRAY_FILTER_USE_KEY);
        if ($namedOrderings !== $orderings) {
            throw new DomainException('Directory orderings require named fields.');
        }

        return new self(Pagination::strict($page, $perPage, $namedOrderings));
    }

    /**
     * @inheritDoc
     */
    public function toArray(): array
    {
        return [
            'page'      => $this->pagination->page(),
            'per_page'  => $this->pagination->perPage(),
            'orderings' => $this->pagination->orderings()
        ];
    }
}
