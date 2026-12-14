<?php declare(strict_types = 1);

namespace Contributte\Datagrid\DataSource;

use Contributte\Datagrid\AggregationFunction\IAggregatable;
use Contributte\Datagrid\AggregationFunction\IAggregationFunction;
use Contributte\Datagrid\Exception\DatagridDateTimeHelperException;
use Contributte\Datagrid\Filter\FilterDate;
use Contributte\Datagrid\Filter\FilterDateRange;
use Contributte\Datagrid\Filter\FilterMultiSelect;
use Contributte\Datagrid\Filter\FilterRange;
use Contributte\Datagrid\Filter\FilterSelect;
use Contributte\Datagrid\Filter\FilterText;
use Contributte\Datagrid\Utils\DateTimeHelper;
use Contributte\Datagrid\Utils\Sorting;
use Dibi\Fluent;
use Dibi\Helpers;
use ReflectionClass;

class DibiFluentDataSource extends FilterableDataSource implements IDataSource, IAggregatable
{

	use DateFilterComparison;

	protected array $data = [];

	public function __construct(protected Fluent $dataSource, protected string $primaryKey)
	{
	}

	public function getCount(): int
	{
		return $this->dataSource->count();
	}

	/**
	 * {@inheritDoc}
	 */
	public function getData(): array
	{
		return $this->data !== [] ? $this->data : $this->dataSource->fetchAll();
	}

	/**
	 * {@inheritDoc}
	 */
	public function filterOne(array $condition): IDataSource
	{
		$this->dataSource->where($condition)->limit(1);

		return $this;
	}

	public function limit(int $offset, int $limit): IDataSource
	{
		$this->dataSource->limit($limit)->offset($offset);

		$this->data = $this->dataSource->fetchAll();

		return $this;
	}

	public function sort(Sorting $sorting): IDataSource
	{
		if (is_callable($sorting->getSortCallback())) {
			call_user_func(
				$sorting->getSortCallback(),
				$this->dataSource,
				$sorting->getSort()
			);

			return $this;
		}

		$sort = $sorting->getSort();

		if ($sort !== []) {
			$this->dataSource->removeClause('ORDER BY');
			$this->dataSource->orderBy($sort);
		} else {
			/**
			 * Has the statement already a order by clause?
			 */
			$this->dataSource->clause('ORDER BY');

			$reflection = new ReflectionClass(Fluent::class);

			$cursorProperty = $reflection->getProperty('cursor');
			$cursor = $cursorProperty->getValue($this->dataSource);

			if (!(bool) $cursor) {
				$this->dataSource->orderBy($this->primaryKey);
			}
		}

		return $this;
	}

	public function processAggregation(IAggregationFunction $function): void
	{
		$function->processDataSource(clone $this->dataSource);
	}

	public function getDataSource(): Fluent
	{
		return $this->dataSource;
	}

	protected function applyFilterDate(FilterDate $filter): void
	{
		$conditions = $filter->getCondition();

		try {
			$date = DateTimeHelper::tryConvertToFilterDate($conditions[$filter->getColumn()], $filter->getPhpFormat());

			if ($this->indexFriendlyDateFilter) {
				[$operator, $upperBound] = DateTimeHelper::getFilterDateSqlUpperBound($date);
				$this->dataSource->where(
					'%n >= ? AND %n ' . $operator . ' ?',
					$filter->getColumn(),
					$date->format('Y-m-d'),
					$filter->getColumn(),
					$upperBound
				);
			} else {
				$this->dataSource->where('DATE(%n) = ?', $filter->getColumn(), $date->format('Y-m-d'));
			}
		} catch (DatagridDateTimeHelperException) {
			// ignore the invalid filter value
		}
	}

	protected function applyFilterDateRange(FilterDateRange $filter): void
	{
		$conditions = $filter->getCondition();

		$valueFrom = $conditions[$filter->getColumn()]['from'];
		$valueTo = $conditions[$filter->getColumn()]['to'];

		if ($valueFrom) {
			try {
				$dateFrom = DateTimeHelper::tryConvertToFilterDate($valueFrom, $filter->getPhpFormat());
				if ($this->indexFriendlyDateFilter) {
					$this->dataSource->where('%n >= ?', $filter->getColumn(), $dateFrom->format('Y-m-d'));
				} else {
					$this->dataSource->where('DATE(%n) >= ?', $filter->getColumn(), $dateFrom->format('Y-m-d'));
				}
			} catch (DatagridDateTimeHelperException) {
				// ignore the invalid filter value
			}
		}

		if ($valueTo) {
			try {
				$dateTo = DateTimeHelper::tryConvertToFilterDate($valueTo, $filter->getPhpFormat());
				if ($this->indexFriendlyDateFilter) {
					[$operator, $upperBound] = DateTimeHelper::getFilterDateSqlUpperBound($dateTo);
					$this->dataSource->where('%n ' . $operator . ' ?', $filter->getColumn(), $upperBound);
				} else {
					$this->dataSource->where('DATE(%n) <= ?', $filter->getColumn(), $dateTo->format('Y-m-d'));
				}
			} catch (DatagridDateTimeHelperException) {
				// ignore the invalid filter value
			}
		}
	}

	protected function applyFilterRange(FilterRange $filter): void
	{
		$conditions = $filter->getCondition();

		$valueFrom = $conditions[$filter->getColumn()]['from'];
		$valueTo = $conditions[$filter->getColumn()]['to'];

		if ($valueFrom || $valueFrom !== '') {
			$this->dataSource->where('%n >= ?', $filter->getColumn(), $valueFrom);
		}

		if ($valueTo || $valueTo !== '') {
			$this->dataSource->where('%n <= ?', $filter->getColumn(), $valueTo);
		}
	}

	protected function applyFilterText(FilterText $filter): void
	{
		$condition = $filter->getCondition();
		$driver = $this->dataSource->getConnection()->getDriver();
		$or = [];

		foreach ($condition as $column => $value) {
			$column = Helpers::escape($driver, $column, Fluent::Identifier);

			if ($filter->isExactSearch()) {
				$this->dataSource->where(sprintf('%s = %%s', $column), $value);

				continue;
			}

			$words = $filter->getSearchTerms((string) $value);

			foreach ($words as $word) {
				$or[] = [sprintf('%s LIKE %%~like~', $column), $word];
			}
		}

		if (count($or) > 1) {
			$this->dataSource->where($filter->hasConjunctionSearch() ? '(%and)' : '(%or)', $or);
		} else {
			$this->dataSource->where($or);
		}
	}

	protected function applyFilterMultiSelect(FilterMultiSelect $filter): void
	{
		$condition = $filter->getCondition();
		$values = $condition[$filter->getColumn()];

		if ((is_countable($values) ? count($values) : 0) > 1) {
			$value1 = array_shift($values);
			$length = count($values);
			$i = 1;

			$this->dataSource->where('(%n = ?', $filter->getColumn(), $value1);

			foreach ($values as $value) {
				if ($i === $length) {
					$this->dataSource->__call('or', ['%n = ?)', $filter->getColumn(), $value]);
				} else {
					$this->dataSource->__call('or', ['%n = ?', $filter->getColumn(), $value]);
				}

				$i++;
			}
		} else {
			$this->dataSource->where('%n = ?', $filter->getColumn(), reset($values));
		}
	}

	protected function applyFilterSelect(FilterSelect $filter): void
	{
		$this->dataSource->where($filter->getCondition());
	}

}
