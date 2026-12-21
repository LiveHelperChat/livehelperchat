<?php

namespace LiveHelperChat\mailConv\helpers;

class ValidationHelper
{
    /**
     * @param string $file_path
     * @param string|null $reason optional, receives the reason why file was considered invalid
     * @return bool
     */
    public static function isValidPDF($file_path, &$reason = null)
    {
        $reason = null;

        // Check if file exists and is readable
        if (!is_file($file_path) || !is_readable($file_path)) {
            $reason = 'File does not exist or is not readable';
            return false;
        }
 
        // Check magic bytes - PDF files must start with '%PDF-'
        $fh = fopen($file_path, 'rb');
        if ($fh === false) {
            $reason = 'File could not be opened';
            return false;
        }
        $magic = fread($fh, 5);
        fclose($fh);
        
        if ($magic !== '%PDF-') {
            $reason = 'File does not start with %PDF- signature';
            return false;
        }

        // Check MIME type using finfo
        if (class_exists('\finfo')) {
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($file_path);
            
            // Accept both standard PDF MIME types
            if ($mime !== 'application/pdf' && $mime !== 'application/x-pdf') {
                $reason = 'Unexpected MIME type - ' . $mime;
                return false;
            }
        }
   
        // lightweight token scan for suspicious PDF objects
        $contents = file_get_contents($file_path, false, null, 0, 2000000); // read up to first 2MB
        // PDF names are case-sensitive and end at whitespace or a delimiter (or end of file).
        // Matching the exact name avoids false positives from random bytes in compressed streams (e.g. "/aA").
        $dangerTokens = ['JavaScript', 'JS', 'OpenAction', 'AA', 'AcroForm', 'Launch', 'EmbeddedFile', 'RichMedia'];
        if (preg_match('#/(' . implode('|', $dangerTokens) . ')(?=[\x00\x09\x0A\x0C\x0D\x20/\[\]<>(){}%]|$)#', $contents, $matches)) {
            $reason = 'Suspicious token found - /' . $matches[1];
            return false;
        }

        return true;
    }
}
