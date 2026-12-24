<?php

declare(strict_types=1);

namespace Maatify\Category\Tests\Unit\Command;

use Closure;
use Maatify\Category\Common\DTO\CategoryIdDTO;
use Maatify\Category\Common\Exception\CategoryInvalidArgumentException;
use Maatify\Category\Content\Mutation\Command\CreateCategoryContentCommand;
use Maatify\Category\Content\Mutation\Command\RestoreCategoryContentCommand;
use Maatify\Category\Content\Mutation\Command\SoftDeleteCategoryContentCommand;
use Maatify\Category\Content\Mutation\Command\UpdateCategoryContentCommand;
use Maatify\Category\Content\Mutation\Command\UpdateCategoryContentDescriptionCommand;
use Maatify\Category\Content\Mutation\Command\UpdateCategoryContentNameCommand;
use Maatify\Category\ContentField\Enum\CategoryContentFieldFormatEnum;
use Maatify\Category\ContentField\Mutation\Command\CreateCategoryContentFieldCommand;
use Maatify\Category\ContentField\Mutation\Command\RestoreCategoryContentFieldCommand;
use Maatify\Category\ContentField\Mutation\Command\SoftDeleteCategoryContentFieldCommand;
use Maatify\Category\ContentField\Mutation\Command\UpdateCategoryContentFieldCommand;
use Maatify\Category\ContentField\Mutation\Command\UpdateCategoryContentFieldValueCommand;
use Maatify\Category\ContentField\Ordering\Command\UpdateCategoryContentFieldDisplayOrderCommand;
use Maatify\Category\Category\Hierarchy\Command\MoveCategoryCommand;
use Maatify\Category\ImageAssignment\Assignment\Command\CreateCategoryImageAssignmentCommand;
use Maatify\Category\ImageAssignment\DTO\CategoryImageAssignmentScopeDTO;
use Maatify\Category\ImageAssignment\Default\Command\ClearCategoryImageAssignmentDefaultCommand;
use Maatify\Category\ImageAssignment\Default\Command\SetCategoryImageAssignmentDefaultCommand;
use Maatify\Category\ImageAssignment\Lifecycle\Command\RestoreCategoryImageAssignmentCommand;
use Maatify\Category\ImageAssignment\Lifecycle\Command\SoftDeleteCategoryImageAssignmentCommand;
use Maatify\Category\ImageAssignment\Ordering\Command\UpdateCategoryImageAssignmentDisplayOrderCommand;
use Maatify\Category\ImageAssignment\Query\Management\Criteria\CategoryImageAssignmentRoleFilterDTO;
use Maatify\Category\ImageRole\Lifecycle\Command\RestoreCategoryImageRoleCommand;
use Maatify\Category\ImageRole\Lifecycle\Command\SoftDeleteCategoryImageRoleCommand;
use Maatify\Category\ImageRole\Lifecycle\Command\UpdateCategoryImageRoleStatusCommand;
use Maatify\Category\ImageRole\Lifecycle\Enum\CategoryImageRoleStatusEnum;
use Maatify\Category\Category\Lifecycle\Command\CreateCategoryCommand;
use Maatify\Category\Category\Lifecycle\Command\RestoreCategoryCommand;
use Maatify\Category\Category\Lifecycle\Command\SoftDeleteCategoryCommand;
use Maatify\Category\Category\Lifecycle\Command\UpdateCategoryStatusCommand;
use Maatify\Category\Category\Lifecycle\Enum\CategoryStatusEnum;
use Maatify\Category\Category\Ordering\Command\UpdateCategoryDisplayOrderCommand;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every Command and DTO input that accepts an integer or string identity must
 * reject values that PHP would otherwise coerce to an ID. Methods that declare
 * an int identity are outside this guarantee.
 */
final class RawIdentityInputTest extends TestCase
{
    /** @param Closure(mixed): object $create */
    #[DataProvider('entryPointProvider')]
    public function testWeakModeCallerCannotCoerceAnIdentity(string $field, bool $nullable, Closure $create): void
    {
        self::assertInstanceOf($create('7')::class, $create(7));

        $invalid = [true, false, 5.0, 5.5, [7], new \stdClass()];
        if (!$nullable) {
            $invalid[] = null;
        }
        foreach ($invalid as $value) {
            try {
                $create($value);
            } catch (CategoryInvalidArgumentException $exception) {
                self::assertStringContainsString('"' . $field . '"', $exception->getMessage());

                continue;
            }
            self::fail(sprintf('%s accepted %s.', $field, get_debug_type($value)));
        }
    }

    /** @return iterable<string, array{string, bool, Closure(mixed): object}> */
    public static function entryPointProvider(): iterable
    {
        $calls = require dirname(__DIR__, 2) . '/Fixtures/weak-mode-calls.php';
        self::assertIsArray($calls);
        $construct = $calls['construct'];
        $call = $calls['call'];
        self::assertInstanceOf(Closure::class, $construct);
        self::assertInstanceOf(Closure::class, $call);

        $text = CategoryContentFieldFormatEnum::TEXT;
        $active = CategoryStatusEnum::ACTIVE;
        $roleActive = CategoryImageRoleStatusEnum::ACTIVE;
        // Class, field, and the arguments around the identity.
        $required = [
            [CategoryIdDTO::class, 'id', [], []],
            [MoveCategoryCommand::class, 'categoryId', [], [null]],
            [UpdateCategoryStatusCommand::class, 'categoryId', [], [$active]],
            [UpdateCategoryDisplayOrderCommand::class, 'categoryId', [], [1]],
            [SoftDeleteCategoryCommand::class, 'categoryId', [], []],
            [RestoreCategoryCommand::class, 'categoryId', [], []],
            [CreateCategoryContentCommand::class, 'categoryId', [], [null, 'Name', null]],
            [UpdateCategoryContentCommand::class, 'contentId', [], ['Name', null]],
            [UpdateCategoryContentNameCommand::class, 'contentId', [], ['Name']],
            [UpdateCategoryContentDescriptionCommand::class, 'contentId', [], [null]],
            [SoftDeleteCategoryContentCommand::class, 'contentId', [], []],
            [RestoreCategoryContentCommand::class, 'contentId', [], []],
            [UpdateCategoryImageRoleStatusCommand::class, 'roleId', [], [$roleActive]],
            [SoftDeleteCategoryImageRoleCommand::class, 'roleId', [], []],
            [RestoreCategoryImageRoleCommand::class, 'roleId', [], []],
            [CreateCategoryImageAssignmentCommand::class, 'categoryId', [], [1]],
            [CreateCategoryImageAssignmentCommand::class, 'mediaAssetId', [1], []],
            [UpdateCategoryImageAssignmentDisplayOrderCommand::class, 'assignmentId', [], [1]],
            [SetCategoryImageAssignmentDefaultCommand::class, 'assignmentId', [], []],
            [ClearCategoryImageAssignmentDefaultCommand::class, 'assignmentId', [], []],
            [SoftDeleteCategoryImageAssignmentCommand::class, 'assignmentId', [], []],
            [RestoreCategoryImageAssignmentCommand::class, 'assignmentId', [], []],
            [CreateCategoryContentFieldCommand::class, 'categoryId', [], ['key', null, null, $text, 'v']],
            [UpdateCategoryContentFieldCommand::class, 'fieldId', [], [$text, 'v']],
            [UpdateCategoryContentFieldValueCommand::class, 'fieldId', [], ['v']],
            [UpdateCategoryContentFieldDisplayOrderCommand::class, 'fieldId', [], [1]],
            [SoftDeleteCategoryContentFieldCommand::class, 'fieldId', [], []],
            [RestoreCategoryContentFieldCommand::class, 'fieldId', [], []],
        ];
        $optional = [
            [CreateCategoryCommand::class, 'parentId', ['code'], []],
            [MoveCategoryCommand::class, 'parentId', [42], []],
            [CategoryImageAssignmentScopeDTO::class, 'roleId', [null, null], []],
        ];

        foreach ([[$required, false], [$optional, true]] as [$cases, $nullable]) {
            foreach ($cases as [$class, $field, $before, $after]) {
                yield $class . '.' . $field => [$field, $nullable, self::objectFactory(
                    static fn(mixed $id): mixed => $construct($class, [...$before, $id, ...$after]),
                )];
            }
        }
        yield 'forRole' => ['roleId', false, self::objectFactory(
            static fn(mixed $id): mixed => $call(CategoryImageAssignmentRoleFilterDTO::forRole(...), $id),
        )];
    }

    /** @return Closure(mixed): object */
    private static function objectFactory(Closure $call): Closure
    {
        return static function (mixed $id) use ($call): object {
            $result = $call($id);
            self::assertIsObject($result);

            return $result;
        };
    }
}
