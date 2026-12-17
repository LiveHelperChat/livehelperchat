<?php

namespace LiveHelperChat\Helpers;

/**
 * Protection against CSV / Formula injection (a.k.a. DDE injection).
 *
 * Spreadsheet applications (Excel, LibreOffice, Google Sheets) interpret cells starting
 * with =, +, -, @, TAB or CR as formulas. Values such as `=cmd|' /C calc'!A0` or `=HYPERLINK(...)`
 * coming from visitors (chat messages, CSP reports, user agents etc.) could be executed
 * when an operator opens an exported file.
 *
 * https://owasp.org/www-community/attacks/CSV_Injection
 */
class CSVHelper
{
    /**
     * Neutralises a single cell value. Numbers (including numeric strings like -5 or +370...) are kept as is.
     */
    public static function sanitizeCell($value)
    {
        if (!is_string($value) || $value === '' || is_numeric($value)) {
            return $value;
        }

        if (in_array($value[0], ['=', '+', '-', '@', "\t", "\r", "\n"], true) || preg_match('/^\s*[=+\-@]/u', $value) || preg_match('/^[\x{FF1D}\x{FF0B}\x{FF0D}\x{FF20}]/u', $value)) {
            return "'" . $value;
        }

        return $value;
    }

    public static function sanitizeRow($row)
    {
        if (!is_array($row)) {
            return $row;
        }

        foreach ($row as $key => $value) {
            $row[$key] = self::sanitizeCell($value);
        }

        return $row;
    }

    /**
     * Drop-in replacement for fputcsv which escapes formula like values.
     */
    public static function fputcsv($handle, $fields, $separator = ',', $enclosure = '"', $escape = '\\')
    {
        return \fputcsv($handle, self::sanitizeRow($fields), $separator, $enclosure, $escape);
    }
}

