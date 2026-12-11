<?php

namespace Tests\Unit;

use LiveHelperChat\Helpers\Department\UseCases;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class DepartmentUseCasesTest extends TestCase
{
    public function test_department_used_in_condition(): void
    {
        $conditionMatcher = new ReflectionMethod(UseCases::class, 'isDepartmentUsedInCondition');

        $this->assertTrue($conditionMatcher->invoke(null, 'online_op_department__1, 4', '', 4), 'operator availability department');
        $this->assertTrue($conditionMatcher->invoke(null, 'lhc.dep_id', '1||4||5', 4), 'department in condition list');
        $this->assertFalse($conditionMatcher->invoke(null, 'lhc.dep_id', '14', 4), 'department ID does not match a substring');
        $this->assertFalse($conditionMatcher->invoke(null, 'other', '4', 4), 'unrelated condition');
    }

    public function test_department_used_in_start_fields(): void
    {
        $fieldMatcher = new ReflectionMethod(UseCases::class, 'isDepartmentUsedInStartFields');
        $fields = [
            'custom_fields' => json_encode([
                [
                    'fieldtype' => 'dropdown',
                    'options' => "{\"name\":\"A\",\"dep_id\":4}\nvalue => B || sales",
                ],
            ]),
        ];

        $this->assertTrue($fieldMatcher->invoke(null, $fields, 4, ''), 'JSON dropdown department');
        $this->assertTrue($fieldMatcher->invoke(null, $fields, 9, 'sales'), 'legacy dropdown department alias');
        $this->assertFalse($fieldMatcher->invoke(null, $fields, 14, 'support'), 'unrelated dropdown department');
        $this->assertFalse($fieldMatcher->invoke(null, ['custom_fields' => 'invalid'], 4, ''), 'invalid custom fields');
    }
}
