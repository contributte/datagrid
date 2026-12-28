<?php declare(strict_types = 1);

namespace Contributte\Datagrid\DataSource;

use ArrayAccess;
use Collator;
use Contributte\Datagrid\AggregationFunction\IAggregatable;
use Contributte\Datagrid\AggregationFunction\IAggregationFunction;
use Contributte\Datagrid\AggregationFunction\IArrayAggregationFunction;
use Contributte\Datagrid\Exception\DatagridArrayDataSourceException;
use Contributte\Datagrid\Exception\DatagridDateTimeHelperException;
use Contributte\Datagrid\Exception\DatagridException;
use Contributte\Datagrid\Filter\Filter;
use Contributte\Datagrid\Filter\FilterDate;
use Contributte\Datagrid\Filter\FilterDateRange;
use Contributte\Datagrid\Filter\FilterMultiSelect;
use Contributte\Datagrid\Filter\FilterRange;
use Contributte\Datagrid\Filter\FilterSelect;
use Contributte\Datagrid\Filter\FilterText;
use Contributte\Datagrid\Utils\DateTimeHelper;
use Contributte\Datagrid\Utils\Sorting;
use DateTime;
use DateTimeInterface;
use Nette\Utils\Strings;

class ArrayDataSource implements IDataSource, IAggregatable
{

	protected array $data = [];

	protected int $count = 0;

	public function __construct(array $dataSource)
	{
		$this->setData($dataSource);
	}

	public function getCount(): int
	{
		return count($this->data);
	}

	/**
	 * {@inheritDoc}
	 */
	public function getData(): array
	{
		return $this->data;
	}

	/**
	 * {@inheritDoc}
	 */
	public function filter(array $filters): void
	{
		foreach ($filters as $filter) {
			if ($filter->isValueSet()) {
				if ($filter->getConditionCallback() !== null) {
					$data = (array) call_user_func_array(
						$filter->getConditionCallback(),
						[$this->data, $filter->getValue()]
					);
					$this->setData($data);
				} else {
					$data = array_filter($this->data, fn ($row) => $this->applyFilter($row, $filter));
					$this->setData($data);
				}
			}
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public function filterOne(array $condition): IDataSource
	{
		foreach ($this->data as $item) {
			foreach ($condition as $key => $value) {
				if ($item[$key] === $value) {
					$this->setData([$item]);

					return $this;
				}
			}
		}

		$this->setData([]);

		return $this;
	}

	public function limit(int $offset, int $limit): IDataSource
	{
		$data = array_slice($this->data, $offset, $limit);
		$this->setData($data);

		return $this;
	}

	public function sort(Sorting $sorting): IDataSource
	{
		if (is_callable($sorting->getSortCallback())) {
			$data = call_user_func(
				$sorting->getSortCallback(),
				$this->data,
				$sorting->getSort()
			);

			if (!is_array($data)) {
				throw new DatagridArrayDataSourceException('Sorting callback has to return array');
			}

			$this->setData($data);

			return $this;
		}

		$sort = $sorting->getSort();

		// SORT_LOCALE_STRING is deprecated since PHP 8.6, Collator keeps sorting by the LC_COLLATE locale
		$locale = setlocale(LC_COLLATE, '0');
		$collator = $locale !== false && preg_match('#^(C|POSIX)([.@]|$)#', $locale) !== 1 && class_exists(Collator::class)
			? new Collator($locale)
			: null;

		foreach ($sort as $column => $order) {
			$data = [];

			foreach ($this->data as $item) {
				$value = is_object($item) ? $item->$column : $item[$column]; // @phpstan-ignore-line
				$sortBy = $value instanceof DateTimeInterface ? $value->format('Y-m-d H:i:s') : (string) $value;

				$data[$sortBy][] = $item;
			}

			if ($collator !== null) {
				uksort($data, fn (int|string $a, int|string $b): int => $order === 'ASC'
					? (int) $collator->compare(strval($a), strval($b))
					: (int) $collator->compare(strval($b), strval($a)));
			} elseif ($order === 'ASC') {
				ksort($data, SORT_STRING);
			} else {
				krsort($data, SORT_STRING);
			}

			$dataSource = [];

			foreach ($data as $i) {
				foreach ($i as $item) {
					$dataSource[] = $item;
				}
			}

			$this->setData($dataSource);
		}

		return $this;
	}

	/**
	 * @throws DatagridException
	 */
	public function processAggregation(IAggregationFunction $function): void
	{
		if (!$function instanceof IArrayAggregationFunction) {
			throw new DatagridException(sprintf(
				'Aggregation function %s has to implement %s to work with ArrayDataSource',
				$function::class,
				IArrayAggregationFunction::class
			));
		}

		$function->processArray($this->data);
	}

	protected function applyFilter(mixed $row, Filter $filter): mixed
	{
		if (is_array($row) || $row instanceof ArrayAccess) {
			if ($filter instanceof FilterDate) {
				return $this->applyFilterDate($row, $filter);
			}

			if ($filter instanceof FilterMultiSelect) {
				return $this->applyFilterMultiSelect($row, $filter);
			}

			if ($filter instanceof FilterDateRange) {
				return $this->applyFilterDateRange($row, $filter);
			}

			if ($filter instanceof FilterRange) {
				return $this->applyFilterRange($row, $filter);
			}

			$condition = $filter->getCondition();

			foreach ($condition as $column => $value) {
				$value = (string) $value;
				$rowVal = (string) $row[$column];

				if ($filter instanceof FilterSelect) {
					return $rowVal === $value;
				}

				if ($filter instanceof FilterText && $filter->isExactSearch()) {
					return $rowVal === $value;
				}

				$words = $filter instanceof FilterText ? $filter->getSearchTerms($value) : explode(' ', $value);

				$rowValue = strtolower(Strings::toAscii((string) $row[$column]));

				$found = [];

				foreach ($words as $word) {
					if (str_contains($rowValue, strtolower(Strings::toAscii($word)))) {
						if ($filter instanceof FilterText && !$filter->hasConjunctionSearch()) {
							return $row;
						} else {
							$found[] = true;
						}
					}
				}

				if (count($found) === count($words)) {
					return $row;
				}
			}
		}

		return false;
	}

	protected function applyFilterMultiSelect(mixed $row, FilterMultiSelect $filter): bool
	{
		$condition = $filter->getCondition();
		$values = $condition[$filter->getColumn()];

		return in_array($row[$filter->getColumn()], $values, true);
	}

	protected function applyFilterRange(mixed $row, FilterRange $filter): bool
	{
		$condition = $filter->getCondition();
		$values = $condition[$filter->getColumn()];

		if ($values['from'] !== null && $values['from'] !== '') {
			if ($values['from'] > $row[$filter->getColumn()]) {
				return false;
			}
		}

		if ($values['to'] !== null && $values['to'] !== '') {
			if ($values['to'] < $row[$filter->getColumn()]) {
				return false;
			}
		}

		return true;
	}

	protected function applyFilterDateRange(mixed $row, FilterDateRange $filter): bool
	{
		$format = $filter->getPhpFormat();
		$condition = $filter->getCondition();
		$values = $condition[$filter->getColumn()];
		$rowValue = $row[$filter->getColumn()];

		if ($values['from'] !== null && $values['from'] !== '') {
			try {
				$dateFrom = DateTimeHelper::tryConvertToFilterDate($values['from'], $format);
				$dateFrom->setTime(0, 0, 0);
			} catch (DatagridDateTimeHelperException) {
				return false;
			}

			if (!($rowValue instanceof DateTime)) {
				/**
				 * Try to convert string to DateTime object
				 */
				try {
					$rowValue = DateTimeHelper::tryConvertToDate($rowValue);
				} catch (DatagridDateTimeHelperException) {
					/**
					 * Otherwise just return raw string
					 */
					return false;
				}
			}

			if ($rowValue->getTimestamp() < $dateFrom->getTimestamp()) {
				return false;
			}
		}

		if ($values['to'] !== null && $values['to'] !== '') {
			try {
				$dateTo = DateTimeHelper::tryConvertToFilterDate($values['to'], $format);
				$dateTo->setTime(23, 59, 59);
			} catch (DatagridDateTimeHelperException) {
				return false;
			}

			if (!($rowValue instanceof DateTime)) {
				/**
				 * Try to convert string to DateTime object
				 */
				try {
					$rowValue = DateTimeHelper::tryConvertToDate($rowValue);
				} catch (DatagridDateTimeHelperException) {
					/**
					 * Otherwise just return raw string
					 */
					return false;
				}
			}

			if ($rowValue->getTimestamp() > $dateTo->getTimestamp()) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Apply fitler date and tell whether row value matches or not
	 */
	protected function applyFilterDate(mixed $row, FilterDate $filter): bool
	{
		$format = $filter->getPhpFormat();
		$condition = $filter->getCondition();

		foreach ($condition as $column => $value) {
			$rowValue = $row[$column];

			try {
				$date = DateTimeHelper::tryConvertToFilterDate($value, $format);
			} catch (DatagridDateTimeHelperException) {
				return false;
			}

			if (!($rowValue instanceof DateTime)) {
				/**
				 * Try to convert string to DateTime object
				 */
				try {
					$rowValue = DateTimeHelper::tryConvertToDateTime($rowValue);
				} catch (DatagridDateTimeHelperException) {
					/**
					 * Otherwise just return raw string
					 */
					return false;
				}
			}

			return $rowValue->format($format) === $date->format($format);
		}

		return false;
	}

	/**
	 * Set the data
	 */
	private function setData(array $dataSource): IDataSource
	{
		$this->data = $dataSource;

		return $this;
	}

}
