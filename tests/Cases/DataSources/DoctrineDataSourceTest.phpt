<?php declare(strict_types = 1);

namespace Contributte\Datagrid\Tests\Cases\DataSources;

use Contributte\Datagrid\DataSource\DoctrineDataSource;
use Contributte\Datagrid\Tests\Files\DateFilterTests;
use Contributte\Datagrid\Tests\Files\TestingDatagridFactory;
use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Query;
use Doctrine\ORM\Query\AST\PathExpression;
use Doctrine\ORM\Query\SqlWalker;
use Doctrine\ORM\Tools\Setup;

require __DIR__ . '/BaseDataSourceTest.phpt';
require_once __DIR__ . '/../../Files/DateFilterTests.php';

final class DoctrineDataSourceTest extends BaseDataSourceTest
{

	use DateFilterTests;

	private Connection $db;

	public function testMidnightTransitionTextBoundaries(): void
	{
		$this->assertMidnightTransitionTextBoundaries();
	}

	public function setUp(): void
	{
		$this->setUpDatabase();

		$config = Setup::createAnnotationMetadataConfiguration([__DIR__ . '/tmp'], true);
		$entityManager = EntityManager::create($this->db, $config);

		$queryBuilder = $entityManager->getRepository('Contributte\\Datagrid\\Tests\\Cases\\DataSources\\User')->createQueryBuilder('e');

		$this->ds = new DoctrineDataSource($queryBuilder, 'id');
		$this->ds->setQueryHint(Query::HINT_CUSTOM_OUTPUT_WALKER, SortableNullsWalker::class);
		$this->ds->setQueryHint('sortableNulls.fields', [
			'e.name' => SortableNullsWalker::NULLS_LAST,
		]);

		$factory = new TestingDatagridFactory();
		$this->grid = $factory->createTestingDatagrid();
	}

	public function testPartialDateFilters(): void
	{
		$this->db->executeStatement('CREATE TABLE dated_items (id INTEGER PRIMARY KEY, created TEXT)');
		foreach ($this->getDateFilterRows() as $row) {
			$this->db->insert('dated_items', $row);
		}

		$config = Setup::createAnnotationMetadataConfiguration([__DIR__ . '/tmp'], true);
		$entityManager = EntityManager::create($this->db, $config);
		$this->assertPartialDateFilters(
			static fn (): DoctrineDataSource => new DoctrineDataSource($entityManager->getRepository(DatedItem::class)->createQueryBuilder('e')->orderBy('e.id'), 'id')
		);
	}

	protected function createDateSource(array $rows): DoctrineDataSource
	{
		$this->db->executeStatement('DROP TABLE IF EXISTS date_rows');
		$this->db->executeStatement('CREATE TABLE date_rows (id INTEGER PRIMARY KEY, created DATETIME)');
		foreach ($rows as $row) {
			$this->db->insert('date_rows', $row);
		}

		$config = Setup::createAnnotationMetadataConfiguration([__DIR__ . '/tmp'], true);
		$entityManager = EntityManager::create($this->db, $config);

		return new DoctrineDataSource($entityManager->getRepository(DateRow::class)->createQueryBuilder('e'), 'id');
	}

	protected function setUpDatabase(): void
	{
		$config = new Configuration();

		$this->db = DriverManager::getConnection(['url' => 'sqlite:///:memory:'], $config);

		$this->db->executeQuery('CREATE TABLE users (
								id      INTEGER      PRIMARY KEY AUTOINCREMENT,
								name    VARCHAR (50),
								age     INTEGER (3),
								address VARCHAR (50)
							);
		');

		foreach ($this->data as $row) {
			$this->db->insert('users', $row);
		}
	}

}

/**
 * All properties are intentionally public so we can convert it to array in getActualResultAsArray
 *
 * @Entity @Table(name="users")
 **/
class User
{

	/** @Id @Column(type="integer") @GeneratedValue **/
	public int $id;

	/** @Column(type="string") **/
	public string $name;

	/** @Column(type="integer") **/
	public int $age;

	/** @Column(type="string") **/
	public string $address;

	public function getId(): int
	{
		return $this->id;
	}

	public function getName(): string
	{
		return $this->name;
	}

	public function setName(string $name): void
	{
		$this->name = $name;
	}

	public function getAge(): int
	{
		return $this->age;
	}

	public function setAge(int $age): void
	{
		$this->age = $age;
	}

	public function getAddress(): string
	{
		return $this->address;
	}

	public function setAddress(string $address): void
	{
		$this->address = $address;
	}

}

/**
 * @Entity @Table(name="dated_items")
 */
class DatedItem
{

	/** @Id @Column(type="integer") */
	public int $id;

	/** @Column(type="string") */
	public string $created;

}

/**
 * @see https://gist.github.com/doctrinebot/ccd63ae93fb80415323d
 */
class SortableNullsWalker extends SqlWalker
{

	public const NULLS_FIRST = 'NULLS FIRST';
	public const NULLS_LAST = 'NULLS LAST';

	/**
	 * {@inheritDoc}
	 */
	public function walkOrderByItem($orderByItem)
	{
		$sql = parent::walkOrderByItem($orderByItem);
		$hint = $this->getQuery()->getHint('sortableNulls.fields');
		$expr = $orderByItem->expression;
		$type = strtoupper($orderByItem->type);

		if (!is_array($hint) || !count($hint)) {
			return $sql;
		}

		if (!$expr instanceof PathExpression || $expr->type !== PathExpression::TYPE_STATE_FIELD) {
			return $sql;
		}

		$index = $expr->identificationVariable . '.' . $expr->field;

		if (!isset($hint[$index])) {
			return $sql;
		}

		$search = $this->walkPathExpression($expr) . ' ' . $type;
		$sql = str_replace($search, $search . ' ' . $hint[$index], $sql);

		return $sql;
	}

}

/**
 * @Entity @Table(name="date_rows")
 */
class DateRow
{

	/** @Id @Column(type="integer") */
	public int $id;

	/** @Column(type="string") */
	public string $created;

}

$test_case = new DoctrineDataSourceTest();
$test_case->run();
