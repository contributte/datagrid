<?php declare(strict_types = 1);

namespace Contributte\Datagrid\Tests\Cases;

require __DIR__ . '/../bootstrap.php';

use Contributte\Datagrid\Datagrid;
use Contributte\Datagrid\Exception\DatagridException;
use Contributte\Datagrid\Tests\Files\TestingDatagridFactoryRouter;
use DateTimeImmutable;
use Nette\Application\AbortException;
use Nette\Application\BadRequestException;
use Nette\Utils\ArrayHash;
use Tester\Assert;
use Tester\TestCase;

final class FilterPresetTest extends TestCase
{

	public function testPresetReplacesStoredFiltersAndResetsOnlyPage(): void
	{
		$grid = $this->createGrid();
		$grid->setDefaultFilter(['name' => 'Default']);
		$grid->setFilter(['name' => 'Old']);
		$grid->saveStorageData('_grid_filters', $grid->filter);
		$grid->saveStorageData('_grid_page', 3);
		$grid->page = 3;
		$grid->perPage = 50;
		$grid->sort = ['name' => 'DESC'];
		$values = ['status' => [0], 'created' => ['from' => '1. 2. 2026']];
		$grid->addFilterPreset('pending', 'Pending', $values);

		Assert::same(['name' => 'Old'], $grid->filter);
		Assert::exception(static fn () => $grid->handleFilterPreset('pending'), AbortException::class);
		Assert::same($values, $grid->filter);
		Assert::same($values, $grid->getStorageData('_grid_filters'));
		Assert::same(1, $grid->page);
		Assert::same(1, $grid->getStorageData('_grid_page'));
		Assert::same(50, $grid->perPage);
		Assert::same(['name' => 'DESC'], $grid->sort);
		Assert::same(['name' => 'Default'], $grid->defaultFilter);
		$form = $grid['filter']['filter'];
		Assert::same('1. 2. 2026', $form['created']['from']->getValue());
		Assert::same('', $form['name']->getValue());
	}

	public function testPresetWithoutStorage(): void
	{
		$grid = $this->createGrid();
		$grid->setRememberState(false);
		$grid->page = 4;
		$grid->addFilterPreset('zero', 'Zero', ['name' => '0']);
		Assert::exception(static fn () => $grid->handleFilterPreset('zero'), AbortException::class);
		Assert::same(1, $grid->page);
		Assert::same(['name' => '0'], $grid->filter);
		Assert::null($grid->getStorageData('_grid_filters'));
	}

	public function testAlreadyCreatedFormIsUpdated(): void
	{
		$grid = $this->createGrid();
		$grid->setFilter(['name' => 'Old', 'created' => ['to' => '2. 2. 2026']]);
		$grid->addFilterPreset('recent', 'Recent', ['created' => ['from' => '1. 2. 2026']]);
		$form = $grid['filter']['filter'];
		Assert::same('Old', $form['name']->getValue());
		Assert::exception(static fn () => $grid->handleFilterPreset('recent'), AbortException::class);
		Assert::same('', $form['name']->getValue());
		Assert::same('', $form['created']['to']->getValue());
		Assert::same('1. 2. 2026', $form['created']['from']->getValue());
	}

	public function testAjaxRedrawAfterApplyingAndEditingPreset(): void
	{
		$grid = $this->createGrid(ajax: true);
		$grid->addFilterPreset('pending', 'Pending', ['status' => [0]]);
		$grid->handleFilterPreset('pending');
		Assert::true($grid->isControlInvalid('grid'));
		Assert::true($grid->isFilterPresetActive('pending'));

		$grid->redrawControl(null, false);
		$form = $grid['filter'];
		$form['filter']['status']->setValue([1]);
		$grid->filterSucceeded($form);
		Assert::true($grid->isControlInvalid('filterPresets'));
		Assert::false($grid->isFilterPresetActive('pending'));
	}

	public function testActivePresetMatchesSubmittedValues(): void
	{
		$grid = $this->createGrid();
		$grid->addFilterPreset('pending', 'Pending', ['status' => [0], 'created' => ['from' => '1. 2. 2026']]);
		$grid->filter = [
			'created' => ArrayHash::from(['from' => '1. 2. 2026', 'to' => '']),
			'status' => ['0'],
		];
		Assert::true($grid->isFilterPresetActive('pending'));
		$grid->filter['name'] = '0';
		Assert::false($grid->isFilterPresetActive('pending'));
	}

	public function testMultiSelectOrderDoesNotChangeActivePreset(): void
	{
		$grid = $this->createGrid();
		$grid->addFilterPreset('both', 'Both', ['status' => [1, 0]]);
		$grid->filter = ['status' => ['0', '1']];
		Assert::true($grid->isFilterPresetActive('both'));
		$grid->filter = ['status' => ['0']];
		Assert::false($grid->isFilterPresetActive('both'));
	}

	public function testDatePresetUsesConfiguredFormats(): void
	{
		$grid = $this->createGrid();
		$grid->addFilterDate('paid', 'Paid')->setFormat('Y-m-d', 'yyyy-mm-dd');
		$date = new DateTimeImmutable('2026-02-01 14:30:00');
		$grid->setFilter(['paid' => $date, 'created' => ['to' => $date]]);
		$form = $grid['filter']['filter'];
		Assert::same('2026-02-01', $form['paid']->getValue());
		Assert::same('1. 2. 2026', $form['created']['to']->getValue());

		$grid->addFilterPreset('today', 'Today', ['paid' => $date, 'created' => ['from' => $date]]);
		Assert::exception(static fn () => $grid->handleFilterPreset('today'), AbortException::class);
		Assert::same(['paid' => '2026-02-01', 'created' => ['from' => '1. 2. 2026']], $grid->filter);
		$grid->filter = ['paid' => '2026-02-01', 'created' => ['from' => '1. 2. 2026', 'to' => '']];
		Assert::true($grid->isFilterPresetActive('today'));
	}

	public function testInvalidPresetsDoNotChangeState(): void
	{
		$grid = $this->createGrid();
		$grid->setFilter(['name' => 'Old']);
		$grid->page = 3;
		$grid->addFilterPreset('draft', 'Draft', ['status' => [0]]);
		foreach ([
			['draft', ['name' => 'Duplicate']],
			['empty', []],
			['missing', ['unknown' => 'value']],
			['invalid', ['status' => 1]],
			['scalar', ['created' => '1. 2. 2026']],
			['range', ['created' => ['until' => 'today']]],
		] as [$key, $values]) {
			Assert::exception(static fn () => $grid->addFilterPreset($key, 'Test', $values), DatagridException::class);
		}

		Assert::exception(static fn () => $grid->handleFilterPreset('unknown'), BadRequestException::class);
		Assert::same(['name' => 'Old'], $grid->filter);
		Assert::same(3, $grid->page);
	}

	private function createGrid(bool $ajax = false): Datagrid
	{
		$factory = new TestingDatagridFactoryRouter();
		$grid = $factory->createTestingDatagrid($ajax)->getComponent('grid');
		$grid->addFilterText('name', 'Name');
		$grid->addFilterMultiSelect('status', 'Status', [0 => 'Pending', 1 => 'Done']);
		$grid->addFilterDateRange('created', 'Created');

		return $grid;
	}

}

(new FilterPresetTest())->run();
