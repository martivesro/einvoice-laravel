<?php

declare(strict_types=1);

namespace Martive\EInvoiceLaravel\Tests\App;

/**
 * A one-page PDF without content, written here for the Factur-X tests:
 * with XMP metadata that claims PDF/A-2b, or without any metadata.
 */
final class MinimalPdf
{
    public static function build(bool $pdfA): string
    {
        $catalog = '<< /Type /Catalog /Pages 2 0 R' . ($pdfA ? ' /Metadata 4 0 R' : '') . ' >>';
        $objects = [
            1 => $catalog,
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] >>',
        ];
        if ($pdfA) {
            $xmp = "<?xpacket begin=\"\u{FEFF}\" id=\"W5M0MpCehiHzreSzNTczkc9d\"?>\n"
                . '<x:xmpmeta xmlns:x="adobe:ns:meta/"><rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#">'
                . '<rdf:Description rdf:about="" xmlns:pdfaid="http://www.aiim.org/pdfa/ns/id/"><pdfaid:part>2</pdfaid:part><pdfaid:conformance>B</pdfaid:conformance></rdf:Description>'
                . "</rdf:RDF></x:xmpmeta>\n<?xpacket end=\"w\"?>";
            $objects[4] = '<< /Type /Metadata /Subtype /XML /Length ' . \strlen($xmp) . " >>\nstream\n" . $xmp . "\nendstream";
        }

        $pdf = "%PDF-1.7\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $number => $body) {
            $offsets[$number] = \strlen($pdf);
            $pdf .= $number . " 0 obj\n" . $body . "\nendobj\n";
        }
        $xref = \strlen($pdf);
        $pdf .= "xref\n0 " . (\count($objects) + 1) . "\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= \sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf . 'trailer' . "\n<< /Size " . (\count($objects) + 1) . " /Root 1 0 R /ID [<00112233445566778899aabbccddeeff> <00112233445566778899aabbccddeeff>] >>\nstartxref\n" . $xref . "\n%%EOF\n";
    }
}
