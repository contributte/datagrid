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
use Contributte\Datagrid\Utils\ArraysHelper;
use Contributte\Datagrid\Utils\DateTimeHelper;
use Contributte\Datagrid\Utils\Sorting;
use Nette\Utils\ArrayHash;
use Nextras\Orm\Collection\DbalCollection;
use Nextras\Orm\Collection\Expression\LikeExpression;
use Nextras\Orm\Collection\ICollection;
use function str_contains;

class NextrasDataSource extends FilterableDataSource implements IDataSource, IAggregatable
{

	protected array $data = [];

	public function __construct(protected ICollection $dataSource, protected string $primaryKey)
	{
	}

	public function getCount(): int
	{
		return $this->dataSource->countStored();
	}

	public function filter(array $filters): void
	{
		foreach ($filters as $filter) {
			$callback = $filter->getConditionCallback();

			if ($callback === null || !$filter->isValueSet()) {
				parent::filter([$filter]);

				continue;
			}

			$value = $filter->getValue();

			if (is_array($value)) {
				$value = ArrayHash::from($value);
			}

			$result = $callback($this->dataSource, $value);

			if ($result instanceof ICollection) {
				$this->dataSource = $result;
			}
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public function getData(): array
	{
		/**
		 * Paginator is better if the query uses ManyToMany associations
		 */
		return $this->data !== []
			? $this->data
			: $this->dataSource->fetchAll();
	}

	/**
	 * {@inheritDoc}
	 */
	public function filterOne(array $condition): IDataSource
	{
		$cond = [];

		foreach ($condition as $key => $value) {
			$cond[$this->prepareColumn($key)] = $value;
		}

		$this->dataSource = $this->dataSource->findBy($cond);

		return $this;
	}

	public function limit(int $offset, int $limit): IDataSource
	{
		$this->dataSource = $this->dataSource->limitBy($limit, $offset);

		return $this;
	}

	public function sort(Sorting $sorting): IDataSource
	{
		if (is_callable($sorting->getSortCallback())) {
			$this->dataSource = call_user_func(
				$sorting->getSortCallback(),
				$this->dataSource,
				$sorting->getSort()
			);

			return $this;
		}

		$sort = $sorting->getSort();

		if ($sort !== []) {
			foreach ($sort as $column => $order) {
				$this->dataSource = $this->dataSource->orderBy(
					$this->prepareColumn((string) $column),
					$order
				);
			}
		} else {
			if ($this->dataSource instanceof DbalCollection) {
				$order = $this->dataSource->getQueryBuilder()->getClause('order');

				if (ArraysHelper::testEmpty($order)) {
					$this->dataSource = $this->dataSource->orderBy(
						$this->prepareColumn($this->primaryKey)
					);
				}
			}
		}

		return $this;
	}

	public function processAggregation(IAggregationFunction $function): void
	{
		$function->processDataSource(clone $this->dataSource);
	}

	public function getDataSource(): ICollection
	{
		return $this->dataSource;
	}

	protected function applyFilterDate(FilterDate $filter): void
	{
		foreach ($filter->getCondition() as $column => $value) {
			try {
				$date = DateTimeHelper::tryConvertToFilterDate($value, $filter->getPhpFormat());
				[$operator, $upperBound] = DateTimeHelper::getFilterDateUpperBound($date);

				$this->dataSource = $this->dataSource->findBy([
					$this->prepareColumn($column) . '>=' => (clone $date)->setTime(0, 0, 0),
					$this->prepareColumn($column) . $operator => $upperBound,
				]);
			} catch (DatagridDateTimeHelperException) {
				// ignore the invalid filter value
			}
		}
	}

	protected function applyFilterDateRange(FilterDateRange $filter): void
	{
		$conditions = $filter->getCondition();

		$valueFrom = $conditions[$filter->getColumn()]['from'];
		$valueTo = $conditions[$filter->getColumn()]['to'];

		$dataCondition = [];

		if ($valueFrom) {
			try {
				$dateFrom = DateTimeHelper::tryConvertToFilterDate(
					$valueFrom,
					$filter->getPhpFormat()
				);
				$dataCondition[$this->prepareColumn($filter->getColumn()) . '>='] = (clone $dateFrom)->setTime(0, 0, 0);
			} catch (DatagridDateTimeHelperException) {
				// ignore the invalid filter value
			}
		}

		if ($valueTo) {
			try {
				$dateTo = DateTimeHelper::tryConvertToFilterDate(
					$valueTo,
					$filter->getPhpFormat()
				);
				[$operator, $upperBound] = DateTimeHelper::getFilterDateUpperBound($dateTo);
				$dataCondition[$this->prepareColumn($filter->getColumn()) . $operator] = $upperBound;
			} catch (DatagridDateTimeHelperException) {
				// ignore the invalid filter value
			}
		}

		if ($dataCondition !== []) {
			$this->dataSource = $this->dataSource->findBy($dataCondition);
		}
	}

	protected function applyFilterRange(FilterRange $filter): void
	{
		$conditions = $filter->getCondition();

		$valueFrom = $conditions[$filter->getColumn()]['from'];
		$valueTo = $conditions[$filter->getColumn()]['to'];

		$dataCondition = [];

		if (is_numeric($valueFrom)) {
			$dataCondition[$this->prepareColumn($filter->getColumn()) . '>='] = $valueFrom;
		}

		if (is_numeric($valueTo)) {
			$dataCondition[$this->prepareColumn($filter->getColumn()) . '<='] = $valueTo;
		}

		if ($dataCondition !== []) {
			$this->dataSource = $this->dataSource->findBy($dataCondition);
		}
	}

	protected function applyFilterText(FilterText $filter): void
	{
		$conditions = [
			$filter->hasConjunctionSearch() ? ICollection::AND : ICollection::OR,
		];

		foreach ($filter->getCondition() as $column => $value) {
			$preparedColumn = $this->prepareColumn($column);

			if ($filter->isExactSearch()) {
				$conditions[] = [
					$preparedColumn => $value,
				];
			} else {
				$words = $filter->getSearchTerms((string) $value);

				foreach ($words as $word) {
					$conditions[] = [
						$preparedColumn . '~' => LikeExpression::contains($word),
					];
				}
			}
		}

		$this->dataSource = $this->dataSource->findBy($conditions);
	}

	protected function applyFilterMultiSelect(FilterMultiSelect $filter): void
	{
		$this->applyFilterSelect($filter);
	}

	protected function applyFilterSelect(FilterSelect $filter): void
	{
		$this->dataSource = $this->dataSource->findBy(
			[$this->prepareColumn($filter->getColumn()) => $filter->getValue()]
		);
	}

	/**
	 * Adjust column from Datagrid 'foreignKey.column' to Nextras 'this->foreignKey->column'
	 */
	private function prepareColumn(string $column): string
	{
		if (str_contains($column, '.')) {
			return str_replace('.', '->', $column);
		}

		return $column;
	}

}
