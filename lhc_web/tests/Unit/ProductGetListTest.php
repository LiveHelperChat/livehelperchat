<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class ProductGetListTest extends TestCase
{
    public function test_product_query_limits(): void
    {
        eval('
            class erLhcoreClassAbstract
            {
                public static $testSession;

                public static function getSession()
                {
                    return self::$testSession;
                }
            }

            class ProductTestQuery
            {
                public $expr;
                public $limits = [];

                public function __construct()
                {
                    $this->expr = $this;
                }

                public function bindValue($value) { return $value; }
                public function eq($field, $value) { return $field; }
                public function in($field, $value) { return $field; }
                public function where($conditions) {}
                public function orderBy($sort) {}
                public function limit($limit, $offset) { $this->limits[] = [$limit, $offset]; }
            }

            class ProductTestSession
            {
                public $query;

                public function createFindQuery($class)
                {
                    return $this->query = new ProductTestQuery();
                }

                public function find($query) { return []; }
            }
        ');

        \erLhcoreClassAbstract::$testSession = new \ProductTestSession();

        \erLhAbstractModelProduct::getList(['limit' => false, 'filter' => ['departament_id' => 4]]);
        $this->assertSame([], \erLhcoreClassAbstract::$testSession->query->limits, 'unlimited direct department query');

        \erLhAbstractModelProduct::getList(['limit' => false, 'filterin' => ['id' => [1, 2]]]);
        $this->assertSame([], \erLhcoreClassAbstract::$testSession->query->limits, 'unlimited related product query');

        \erLhAbstractModelProduct::getList(['limit' => 20, 'offset' => 10]);
        $this->assertSame([[20, 10]], \erLhcoreClassAbstract::$testSession->query->limits, 'explicit pagination');

        \erLhAbstractModelProduct::getList();
        $this->assertSame([[500, 0]], \erLhcoreClassAbstract::$testSession->query->limits, 'default pagination');
    }
}
