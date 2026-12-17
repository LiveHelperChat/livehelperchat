<?php

namespace LiveHelperChat\Helpers;

/**
 * PHPExcel value binder which never turns strings into formulas implicitly (CSV/Formula injection protection).
 * Default binder treats any string starting with "=" as a formula, e.g. `=cmd|' /C calc'!A0` coming from a visitor.
 *
 * Intentional formulas must be written with setCellValueExplicit(..., \PHPExcel_Cell_DataType::TYPE_FORMULA)
 */
class ExcelSafeValueBinder extends \PHPExcel_Cell_DefaultValueBinder implements \PHPExcel_Cell_IValueBinder
{
    public function bindValue(\PHPExcel_Cell $cell, $value = null)
    {
        if (is_string($value)) {
            $value = \PHPExcel_Shared_String::SanitizeUTF8($value);
        }

        $type = self::dataTypeForValue($value);

        if ($type === \PHPExcel_Cell_DataType::TYPE_FORMULA) {
            $type = \PHPExcel_Cell_DataType::TYPE_STRING;
        }

        $cell->setValueExplicit($value, $type);

        return true;
    }
}
