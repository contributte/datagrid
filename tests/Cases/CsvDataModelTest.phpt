<?php declare(strict_types = 1);

namespace Contributte\Datagrid\Tests\Cases;

use Contributte\Datagrid\CsvDataModel;
use Contributte\Datagrid\Datagrid;
use Contributte\Datagrid\Row;
use Contributte\Datagrid\Tests\Files\TestingDatagridFactory;
use Tester\Assert;
use Tester\TestCase;

require __DIR__ . '/../bootstrap.php';

final class CsvDataModelTest extends TestCase
{

	private Datagrid $grid;

	public function setUp(): void
	{
		$this->grid = (new TestingDatagridFactory())->createTestingDatagrid();
	}

	public function testLinkWithIcon(): void
	{
		$this->grid->addColumnLink('name', 'Name')->setIcon('building');

		Assert::same(['Tom & "Jerry"'], $this->getRow('Tom & "Jerry"'));
	}

	public function testLinkWithoutIcon(): void
	{
		$this->grid->addColumnLink('name', 'Name');

		Assert::same(['Tom & "Jerry"'], $this->getRow('Tom & "Jerry"'));
	}

	public function testPlainTextIsNotDecoded(): void
	{
		$this->grid->addColumnText('name', 'Name');

		Assert::same(['Tom &amp; Jerry'], $this->getRow('Tom &amp; Jerry'));
	}

	private function getRow(string $name): array
	{
		$model = new CsvDataModel([], $this->grid->getColumns(), $this->grid->getTranslator());

		return $model->getRow(new Row($this->grid, ['id' => 1, 'name' => $name], 'id'));
	}

}

(new CsvDataModelTest())->run();
