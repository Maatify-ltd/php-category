<?php

declare(strict_types=1);

namespace Maatify\Category\ContentField\Service;

use Maatify\Category\Common\DTO\CategoryIdDTO;
use Maatify\Category\Common\Enum\CategoryDeletedStateEnum;
use Maatify\Category\ContentField\DTO\CategoryContentFieldScopeDTO;
use Maatify\Category\ContentField\Repository\CategoryContentFieldCommandRepositoryInterface;
use Maatify\Category\ContentField\Exception\CategoryContentFieldNotFoundException;
use Maatify\Category\ContentField\Mutation\Command\CreateCategoryContentFieldCommand;
use Maatify\Category\ContentField\Mutation\Command\RestoreCategoryContentFieldCommand;
use Maatify\Category\ContentField\Mutation\Command\SoftDeleteCategoryContentFieldCommand;
use Maatify\Category\ContentField\Mutation\Command\UpdateCategoryContentFieldCommand;
use Maatify\Category\ContentField\Mutation\Command\UpdateCategoryContentFieldValueCommand;
use Maatify\Category\ContentField\Ordering\Command\UpdateCategoryContentFieldDisplayOrderCommand;
use Maatify\Category\ContentField\Query\DTO\CategoryContentFieldCollectionDTO;
use Maatify\Category\ContentField\Query\DTO\CategoryContentFieldDTO;
use Maatify\Category\ContentField\Query\Management\Criteria\CategoryContentFieldListCriteriaDTO;
use Maatify\Category\ContentField\Query\Management\Repository\CategoryContentFieldManagementReadQueryInterface;
use Maatify\Category\ContentField\Query\Repository\CategoryContentFieldQueryReaderInterface;
use Maatify\Category\ContentField\Query\Consumer\Repository\CategoryContentFieldReadQueryInterface;
use Maatify\Category\Category\Exception\CategoryNotFoundException;
use Maatify\Category\Category\Query\Repository\CategoryQueryReaderInterface;
use Maatify\Category\Common\Criteria\CategoryVisibleListCriteriaDTO;
use Maatify\PhpPersistence\Transaction\Repository\TransactionRunnerInterface;
use Maatify\PhpPersistence\Pagination\Criteria\PageRequest;
use Maatify\PhpPersistence\Pagination\DTO\PageResultDTO;
use Maatify\SharedCommon\Contracts\ClockInterface;

/** Owns Category Content Field lifecycle and exact-scope ordering only. */
final readonly class ContentFieldService implements ContentFieldServiceInterface
{
    public function __construct(
        private CategoryContentFieldCommandRepositoryInterface $commandRepository,
        private CategoryQueryReaderInterface $categoryQueryReader,
        private CategoryContentFieldQueryReaderInterface $queryReader,
        private CategoryContentFieldReadQueryInterface $visibleReader,
        private CategoryContentFieldManagementReadQueryInterface $managementReader,
        private TransactionRunnerInterface $transaction,
        private ClockInterface $clock,
    ) {}

    /** {@inheritDoc} */
    public function create(CreateCategoryContentFieldCommand $command): int
    {
        return $this->transaction->run(function () use ($command): int {
            $this->requireActiveCategoryForUpdate($command->categoryId);

            return $this->commandRepository->create($command, $this->clock->now());
        });
    }

    /** {@inheritDoc} */
    public function update(UpdateCategoryContentFieldCommand $command): void
    {
        $this->transaction->run(function () use ($command): void {
            $this->requireActiveFieldForUpdate($command->fieldId);

            if (!$this->commandRepository->update($command, $this->clock->now())) {
                throw CategoryContentFieldNotFoundException::withId($command->fieldId);
            }
        });
    }

    /** {@inheritDoc} */
    public function updateValue(UpdateCategoryContentFieldValueCommand $command): void
    {
        $this->transaction->run(function () use ($command): void {
            $field = $this->requireActiveFieldForUpdate($command->fieldId);
            $updated = $this->commandRepository->update(
                new UpdateCategoryContentFieldCommand($field->id, $field->format, $command->value),
                $this->clock->now(),
            );

            if (!$updated) {
                throw CategoryContentFieldNotFoundException::withId($command->fieldId);
            }
        });
    }

    /** {@inheritDoc} */
    public function updateDisplayOrder(UpdateCategoryContentFieldDisplayOrderCommand $command): void
    {
        $this->transaction->run(function () use ($command): void {
            $this->requireActiveFieldForUpdate($command->fieldId);

            if (!$this->commandRepository->updateDisplayOrder($command, $this->clock->now())) {
                throw CategoryContentFieldNotFoundException::withId($command->fieldId);
            }
        });
    }

    /** {@inheritDoc} */
    public function softDelete(SoftDeleteCategoryContentFieldCommand $command): void
    {
        $this->transaction->run(function () use ($command): void {
            $this->requireActiveFieldForUpdate($command->fieldId);

            if (!$this->commandRepository->softDelete($command, $this->clock->now())) {
                throw CategoryContentFieldNotFoundException::withId($command->fieldId);
            }
        });
    }

    /** {@inheritDoc} */
    public function restore(RestoreCategoryContentFieldCommand $command): void
    {
        // Discover the owner before the package can open its own snapshot.
        $categoryId = $this->queryReader->findContentFieldOwnerIdForRestore($command->fieldId);
        $this->transaction->run(function () use ($command, $categoryId): void {
            // Prefer the owning Category lock that creation takes first, so that
            // restores in one ordering scope queue there when discovery is current.
            if ($categoryId !== null) {
                $this->categoryQueryReader->findByIdForUpdate($categoryId);
            }
            $this->requireFieldForUpdate($command->fieldId);

            if (!$this->commandRepository->restore($command, $this->clock->now())) {
                throw CategoryContentFieldNotFoundException::withId($command->fieldId);
            }
        });
    }

    /** {@inheritDoc} */
    public function listVisibleForCategory(
        int $categoryId,
        CategoryContentFieldScopeDTO $scope,
        CategoryVisibleListCriteriaDTO $criteria = new CategoryVisibleListCriteriaDTO(),
    ): CategoryContentFieldCollectionDTO {
        $id = (new CategoryIdDTO($categoryId, 'categoryId'))->value;

        return $this->visibleReader->listVisibleContentFields($id, $scope, $criteria);
    }

    /** {@inheritDoc} */
    public function getByIdForManagement(
        int $fieldId,
        CategoryDeletedStateEnum $deletedState = CategoryDeletedStateEnum::NON_DELETED,
    ): CategoryContentFieldDTO {
        $id = (new CategoryIdDTO($fieldId, 'fieldId'))->value;
        $field = $this->managementReader->findContentFieldById($id, $deletedState);

        if ($field === null) {
            throw CategoryContentFieldNotFoundException::withId($id);
        }

        return $field;
    }

    /** {@inheritDoc} */
    public function listForManagement(CategoryContentFieldListCriteriaDTO $criteria): CategoryContentFieldCollectionDTO
    {
        return $this->managementReader->listContentFields($criteria);
    }

    /** {@inheritDoc} */
    public function paginateForManagement(
        CategoryContentFieldListCriteriaDTO $criteria,
        PageRequest $pageRequest,
    ): PageResultDTO {
        return $this->managementReader->paginateContentFields($criteria, $pageRequest);
    }

    private function requireActiveCategoryForUpdate(int $categoryId): void
    {
        if ($this->categoryQueryReader->findActiveByIdForUpdate($categoryId) === null) {
            throw CategoryNotFoundException::withId($categoryId);
        }
    }

    private function requireActiveFieldForUpdate(int $fieldId): CategoryContentFieldDTO
    {
        $field = $this->requireFieldForUpdate($fieldId);

        if ($field->deletedAt !== null) {
            throw CategoryContentFieldNotFoundException::withId($fieldId);
        }

        return $field;
    }

    private function requireFieldForUpdate(int $fieldId): CategoryContentFieldDTO
    {
        $field = $this->queryReader->findContentFieldByIdForUpdate($fieldId);

        if ($field === null) {
            throw CategoryContentFieldNotFoundException::withId($fieldId);
        }

        return $field;
    }
}
