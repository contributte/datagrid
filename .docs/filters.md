# Filters

- [Api](#api)
    - [Placeholder](#placeholder)
    - [Custom where condition](#custom-where-condition)
    - [Templates:](#templates)
    - [Filter blocks](#filter-blocks)
    - [Filter type blocks](#filter-type-blocks)
    - [Removing filter](#removing-filter)
- [FilterText](#filtertext)
- [FilterSelect](#filterselect)
- [FilterMultiSelect](#filtermultiselect)
- [FilterDate](#filterdate)
- [FilterRange](#filterrange)
- [FilterDateRange](#filterdaterange)
- [Filter presets](#filter-presets)
- [Default filter values](#default-filter-values)
    - [Resetting filter to default values](#resetting-filter-to-default-values)
- [Filters rendering](#filters-rendering)
- [Outer filters rendering](#outer-filters-rendering)
- [Storage - filters / filter values changed](#storage---filters--filter-values-changed)
- [URL refreshing - history API](#url-refreshing---history-api)
- [Auto submit](#auto-submit)
- [Shareable filter URLs](#shareable-filter-urls)

-----

## Api

Either you can add filter to existing column by defining column and filter separately:

```php
$grid->addColumnText('name', 'Name');
$grid->addFilterText('name', 'Name');
```

Or you can add a filter directly to column definition:

```php
$grid->addColumnText('name', 'Name')
	->setFilterText();
```

There are several filter classes and they all have some common behaviour and properties. Let's start with parameters, I will take a `FilterText` as an example.

```php
/**
 * $key, $name, $columns
 */
$grid->addFilterText('name', 'Name');

/**
 * Equivalent
 */
$grid->addFilterText('name', 'Name', 'name');

/**
 * Same functionality - search in column 'name'
 */
$grid->addFilterText('x_foo', 'Name', 'name');
```

`FilterText` is a little bit different than other filters. It can search in multiple columns. Here's how you do that:

```php
$grid->addFilterText('name', 'Search', ['name', 'surname', 'company', 'address']);
```

### Placeholder

```php
$grid->addFilterText('all', 'Search:', ['name', 'id'])
	->setPlaceholder('Search...');
```

### Custom where condition

```php
$grid->addFilterText('custom', 'Custom search:', 'name')
	->setCondition(function(Dibi\Fluent $fluent, $value) {
		/**
		 * The data source is here DibiFluent
		 * No matter what data source you are using,
		 * prepared data source will be passed as the first parameter of your callback function
		 *
		 * If you are using `NextrasDataSource` (DbalCollection),
		 * functions as `findBy` don't work. You need to use `$collection->getQueryBuilder->...` syntax.
		 * See https://github.com/contributte/datagrid/pull/298 for detailed information.
		 */
		$fluent->where('id > ?', strlen($value));
	});
```


When using `NetteDatabaseDataSource`, the callback receives the data source instance. Use `addWhereCondition()` to append raw SQL conditions:

```php
$grid->addFilterText('custom', 'Custom search:', 'name')
	->setCondition(function(NetteDatabaseDataSource $dataSource, $value) {
		$dataSource->addWhereCondition('id > ?', [strlen($value)]);
	});
```

### Templates:

Filters can also have their own templates:

```php
$grid->addFilterText('name', 'Name:')
	->setTemplate(__DIR__ . '/templates/filter_name.latte');
```

There is how the default FilterText template looks like:

```latte
{**
 * @param Filter                         $filter
 * @param Nette\Forms\Controls\TextInput $input
 *}

<div class="row">
	{label $input class => 'col-sm-3 control-label' /}
	<div class="col-sm-9">
		{input $input, class => 'form-control form-control-sm', data-autosubmit => true}
	</div>
</div>

```

### Filter blocks

User can define filter template via `{block}` macro:

```php
$grid->setTemplateFile(__DIR__ . '/my-grid-template.latte');
$grid->addFilterText('name', 'Name:');
```

And the `my-grid-template.latte`:

```latte
{block filter-name}
{input $input}

```

Arguments `$filter` (Filter class instance), `$input` (filter form input) and `$outer` (true or false) are passed to the block. You can inspire yourself with native filter templates, for example text filter template can be found int `vendor/ublaboo/datagrid/src/templates/datagrid_filter_text.latte`.

### Filter type blocks

Macro

### Removing filter

You can remove filter from grid like so:

```php
$grid->addFilterText('foo', 'Name', 'name');
$grid->removeFilter('foo');
```

## FilterText

By default, when you type "foo bar", `FilterText` will split input words into n single phrases (`... OR (<column> LIKE "%foo%") OR (<column> LIKE "%bar%")`). That behaviour can be overridden:

```php
$grid->addFilterText('name', 'Name')
	->setSplitWordsSearch(false);
```

If you need to find rows, that contains "foo" and "bar" (not just one of them), you can use `setConjunctionSearch()`.

```php
$grid->addFilterText('name', 'Name')
	->setConjunctionSearch();
```

### Quoted phrases (opt-in)

Use double quotes to group words into one search term, e.g. `"red blue" paint`
searches for `red blue` and `paint`:

```php
$grid->addFilterText('name', 'Search', ['name', 'address'])
	->setQuotedPhraseSearch();
```

This option is off by default. Elasticsearch ignores it.

## FilterSelect

`FilterSelect` has one more parameter - options:

```php
$grid->addFilterSelect('status', 'Status:', ['' => 'All', 1 => 'On', 2 => 'Off']);

/**
 * Equivalent
 */
$grid->addFilterSelect('status', 'Status:', ['' => 'All', 1 => 'On', 2 => 'Off'], 'status');
```

Again, you can use custom condition callback, the same in all other filters.

## FilterMultiSelect

Api of `FilterMultiSelect` is the same as of FilterSelect

```php
$grid->addFilterMultiSelect('status', 'Status:', [1 => 'On', 2 => 'Off', 3 => 'Another option']);
```

Keep in mind that `FilterMultiSelect` uses a selectpicker JS library. Read more in [Assets](assets.md).

## FilterDate

```php
$grid->addFilterDate('created', 'User registered on');
```

This filter also has some special features. First, it shows datepicker. Second, You can set date format. Sadly, JavaScript has different date formatting modifiers, so you have to set them both at once:

```php
/**
 * This is default formatting
 * $php_format, $js_format
 */
$grid->addFilterDate('created', 'User registered on')
	->setFormat('j. n. Y', 'd. m. yyyy');
```

**Behavior change:** `FilterDate` and `FilterDateRange` now parse text only in the configured PHP format,
rejecting invalid calendar dates and other formats instead of guessing with `strtotime()`.
Numeric day/month formats ending in `Y` or `y` also accept an omitted year (for example,
`12.5.` with `j. n. Y`); this always means the current year in the application's timezone,
so `28.12.` entered in January is in the future.
Invalid inputs follow the data source's existing policy;
custom condition callbacks still receive the raw input.

## FilterRange

This filter renders two inputs: From and To. If you want to set inputs placeholders, you have to set both in an array.

```php
$grid->addFilterRange('price_range', 'Price:', 'price');
```

## FilterDateRange

`FilterDateRange` is similar:

```php
$grid->addFilterDateRange('date_created', 'User registered:');
```

### Date comparisons

Nette Selection, Nette SQL and Dibi Fluent use index-friendly calendar-day ranges
by default (`column >= day AND column < next_day`); Doctrine, Doctrine Collection
and Nextras also use an exclusive next-day upper bound to include fractional seconds.
For timezone-bearing or noncanonical text, call `setIndexFriendlyDateFilter(false)`
on the Nette or Dibi data source to retain its legacy `DATE(column)` comparisons.
MSSQL-specific overrides, input parsing and custom filter callbacks are unchanged.

## Filter presets

Register named combinations after adding the filters. Each preset appears as a link above the grid.
Use the same value shapes as for default filters. Dates can be strings in the filter's PHP format
or `DateTimeInterface` objects.

```php
$grid->addFilterSelect('status', 'Status', ['pending' => 'Pending', 'done' => 'Done']);
$grid->addFilterDateRange('created', 'Created')->setFormat('Y-m-d', 'yyyy-mm-dd');

$grid->addFilterPreset('pending', 'Pending', ['status' => 'pending']);
$grid->addFilterPreset('pendingToday', 'Pending today', [
    'status' => 'pending',
    'created' => ['from' => new DateTimeImmutable('today'), 'to' => new DateTimeImmutable('today')],
]);
```

Selecting a preset replaces all current filters and returns to the first page.
Sorting and page size stay unchanged. You can edit the filters afterwards.
Reset still follows `setDefaultFilter()`. No presets are shown by default.

## Default filter values

Datagrid filters can have default filter values. Once user changes the filter, default values are no longer applied to the filter. Example usage:

```php
$grid->setDefaultFilter(['status' => 1, 'name' => 'Joe']);
```

**Notice!** Values of `FilterRange`, `FilterDateRange` and `FilterMultiSelect` must be of type array:

```php
$grid->addFilterMultiSelect('status', 'Status:', [
	0 => 'Offline',
	1 => 'Online',
	2 => 'Standby'
]);

$grid->addFilterRange('age', 'Age');

$grid->setDefaultFilter(['status' => [1], 'age' => ['from' => 18]]);
```

### Resetting filter to default values

By default, once you reset the filter, default filter values are applied. If you don't want to apply them after resetting the filter, pass false as a second parameter to `Datagrid::setDefaultFilter()`:

```php
$grid->setDefaultFilter(['id' => 10], false);
```

## Filters rendering

Note that **if** you are **rendering** filter **in** datagrid table, you have to choose identical keys for column and filter:

```php
$grid->addColumnText('name', 'Name');
$grid->addFilterText('name', 'Name');

/**
 * This filter won't show up, because it has different key name
 */
$grid->addFilterText('search', 'Name', 'name');
```

## Outer filters rendering

You can set outer filters rendering:

```php
$grid->setOuterFilterRendering(); // - that is true. Or $grid->setOuterFilterRendering(false);
```


## Storage - filters / filter values changed

When you set some filters and the user performs filtering, values are stored in storage. Later, when filters are changed (for example, some select options are removed, etc.), the datagrid will throw an exception because it cannot find specific filters or filter values that are still stored in storage. You can suppress this exception:

```php
$grid->setStrictStorageFilterValues(false);
```

See [state storage](state-storage.md) for more information about storage.



## URL refreshing - history API

Second, grid refreshes URL via history API. So when you refresh, there is always current url. That can be also disabled:

```php
$grid->setRefreshUrl(false); // Or enabled again: $grid->setRefreshUrl(true);
```

## Auto submit

Datagrid filter is submitted automatically after keypress (there is of course a little delay). If you want to disable that feature and use customizable submit button instead, use this code:

```php
$grid->setAutoSubmit(false);
```

## Shareable filter URLs

By default, the filter form uses the POST method, which means filter values are not reflected in the browser URL and cannot be shared via a link (e.g. in an email).

To make filter values part of the URL, switch the form method to GET:

```php
Datagrid::$formMethod = 'GET';
```

With GET method, after applying filters the browser URL will contain the filter values as query parameters. Sharing or bookmarking that URL will open the grid with the same filters pre-applied.

Resetting filters works correctly — the reset action redirects to a clean URL without filter parameters.

> **Note:** `$formMethod` is a static property, so changing it affects all datagrid instances on the page.
>
> Keep in mind that filter values will be visible in the URL and in server access logs. Avoid using GET method if filters may contain sensitive data.
