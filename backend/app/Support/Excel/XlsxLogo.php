<?php

declare(strict_types=1);

namespace App\Support\Excel;

use ZipArchive;

/**
 * Puts a logo at the top left of every sheet of a finished .xlsx file.
 * OpenSpout can't write pictures, so this adds the parts Excel needs for
 * one to the file itself. A logo that can't be read is left out: the file
 * stays as it was.
 */
final class XlsxLogo
{
    private const REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private const EMU_PER_PIXEL = 9525;

    public static function add(string $path, ?string $logoPath, int $height = 58): void
    {
        $image = $logoPath === null || ! is_file($logoPath) ? false : @imagecreatefromstring((string) file_get_contents($logoPath));
        if ($image === false) {
            return;
        }
        // Always a PNG, whatever was uploaded (Excel can't show WebP).
        if (! imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }
        imagealphablending($image, false);
        imagesavealpha($image, true);
        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();
        $cy = $height * self::EMU_PER_PIXEL;
        $cx = (int) round($cy * imagesx($image) / imagesy($image));

        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            return;
        }
        $types = (string) $zip->getFromName('[Content_Types].xml');
        $sheets = [];
        for ($n = 1; ($xml = $zip->getFromName("xl/worksheets/sheet{$n}.xml")) !== false; $n++) {
            $sheets[$n] = $xml;
        }

        foreach ($sheets as $n => $xml) {
            $tag = '<drawing r:id="rIdLogo"/>';
            // Excel wants the parts of a sheet in order: a drawing goes before comments' legacyDrawing.
            $xml = str_contains($xml, '<legacyDrawing ')
                ? str_replace('<legacyDrawing ', $tag.'<legacyDrawing ', $xml)
                : str_replace('</worksheet>', $tag.'</worksheet>', $xml);
            $zip->addFromString("xl/worksheets/sheet{$n}.xml", $xml);

            $relsName = "xl/worksheets/_rels/sheet{$n}.xml.rels";
            $rels = $zip->getFromName($relsName) ?: self::rels('');
            $rel = '<Relationship Id="rIdLogo" Type="'.self::REL."/drawing\" Target=\"../drawings/logo{$n}.xml\"/>";
            $zip->addFromString($relsName, str_replace('</Relationships>', $rel.'</Relationships>', $rels));

            $zip->addFromString("xl/drawings/logo{$n}.xml", self::drawing($cx, $cy));
            $zip->addFromString("xl/drawings/_rels/logo{$n}.xml.rels", self::rels('<Relationship Id="rId1" Type="'.self::REL.'/image" Target="../media/logo.png"/>'));
            $types = str_replace('</Types>', "<Override PartName=\"/xl/drawings/logo{$n}.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.drawing+xml\"/></Types>", $types);
        }

        if (! str_contains($types, 'Extension="png"')) {
            $types = (string) preg_replace('/(<Types[^>]*>)/', '$1<Default Extension="png" ContentType="image/png"/>', $types, 1);
        }
        $zip->addFromString('xl/media/logo.png', $png);
        $zip->addFromString('[Content_Types].xml', $types);
        $zip->close();
    }

    private static function rels(string $inside): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$inside.'</Relationships>';
    }

    private static function drawing(int $cx, int $cy): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<xdr:wsDr xmlns:xdr="http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main">'
            .'<xdr:oneCellAnchor><xdr:from><xdr:col>0</xdr:col><xdr:colOff>95250</xdr:colOff><xdr:row>0</xdr:row><xdr:rowOff>19050</xdr:rowOff></xdr:from>'
            ."<xdr:ext cx=\"{$cx}\" cy=\"{$cy}\"/>"
            .'<xdr:pic><xdr:nvPicPr><xdr:cNvPr id="2" name="Logo"/><xdr:cNvPicPr><a:picLocks noChangeAspect="1"/></xdr:cNvPicPr></xdr:nvPicPr>'
            .'<xdr:blipFill><a:blip xmlns:r="'.self::REL.'" r:embed="rId1"/><a:stretch><a:fillRect/></a:stretch></xdr:blipFill>'
            ."<xdr:spPr><a:xfrm><a:off x=\"0\" y=\"0\"/><a:ext cx=\"{$cx}\" cy=\"{$cy}\"/></a:xfrm><a:prstGeom prst=\"rect\"><a:avLst/></a:prstGeom></xdr:spPr>"
            .'</xdr:pic><xdr:clientData/></xdr:oneCellAnchor></xdr:wsDr>';
    }
}
