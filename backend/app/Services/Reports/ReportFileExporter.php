<?php

namespace App\Services\Reports;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use ZipArchive;

/**
 * Transforme un rapport (fait par PeriodicReportService) en fichier :
 * Excel (.xlsx), Word (.docx) ou CSV. Tous suivent le modèle « Documents et
 * rapports » de la charte : logo en haut à gauche, « Rapport · date » à
 * droite, un filet bleu, le titre, la période, les chiffres clés, les
 * tableaux, puis un pied Vert Forêt.
 */
class ReportFileExporter
{
    /** Les formats qu'on sait écrire. */
    public const FORMATS = [
        'xlsx' => ['Excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        'docx' => ['Word', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
        'csv' => ['CSV', 'text/csv; charset=UTF-8'],
    ];

    /** Les couleurs de la charte (sans le #). */
    private const BLUE = '4872C9';

    private const FOREST = '3F6A40';

    private const ORANGE = 'A46224';

    private const INK = '1F2937';

    /** Le vert de « Care » sur la page de connexion. */
    private const CARE = '2E7D32';

    private const GREY = '6B7280';

    private const BORDER = 'E5E7EB';

    private const SOFT = 'F7F8F5';

    /** Le fond des panneaux et du total (modèle du porteur). */
    private const PANEL = 'F2F5FA';

    /** La largeur utile d'une page A4 paysage, en vingtièmes de point. */
    private const PAGE = 15398;

    /** Le nom du fichier : « PharmaCare-dispensations-mensuel-2026-12-01.xlsx ». */
    public function filename(array $report, string $format): string
    {
        $kind = ['day' => 'journalier', 'week' => 'hebdomadaire', 'month' => 'mensuel', 'year' => 'annuel'][$report['period']['kind']] ?? 'rapport';
        $type = ['activity' => 'activite', 'stock' => 'stock', 'dispensations' => 'dispensations', 'receipts' => 'receptions', 'inventories' => 'inventaires', 'orders' => 'commandes', 'expiries' => 'peremptions'][$report['type']] ?? 'rapport';

        return 'PharmaCare-'.$type.'-'.$kind.'-'.$report['period']['start'].'.'.$format;
    }

    /** Écrit le fichier et rend ses octets. */
    public function render(array $report, string $format): string
    {
        return match ($format) {
            'xlsx' => $this->xlsx($report),
            'docx' => $this->docx($report),
            'csv' => $this->csv($report),
        };
    }

    /** Une valeur écrite à la française, pour le texte (Word, CSV, PDF). */
    public static function text(mixed $value, string $type): string
    {
        if ($value === null || $value === '') {
            return $type === 'text' ? '' : '—';
        }

        return match ($type) {
            'date' => preg_match('/^(\d{4})-(\d{2})-(\d{2})/', (string) $value, $m) ? $m[3].'/'.$m[2].'/'.$m[1] : (string) $value,
            'quantity', 'number' => self::number((float) $value, fmod((float) $value, 1.0) === 0.0 ? 0 : 2),
            'money' => self::number((float) $value, 0).' FCFA',
            'percent' => self::number((float) $value, 2).' %',
            default => (string) $value,
        };
    }

    /** « 12 500 » ou « 2,5 » : espace insécable entre les milliers, virgule décimale. */
    public static function number(float $value, int $decimals = 0): string
    {
        return number_format($value, $decimals, ',', "\u{00A0}");
    }

    /** Une valeur de chiffre clé, avec son unité. */
    public static function summaryText(array $item): string
    {
        $unit = $item['unit'] ?? null;
        if ($unit === 'money') {
            return self::text($item['value'], 'money');
        }

        return self::text($item['value'], 'number').($unit ? ' '.$unit : '');
    }

    /**
     * Les panneaux de chiffres clés du modèle du porteur : les chiffres qui se
     * suivent avec le même « group » vont dans le même panneau.
     *
     * @return list<array{title: string, items: list<array>}>
     */
    public static function summaryGroups(array $report): array
    {
        $groups = [];
        foreach ($report['summary'] as $item) {
            $title = $item['group'] ?? 'Synthèse';
            if ($groups === [] || $groups[array_key_last($groups)]['title'] !== $title) {
                $groups[] = ['title' => $title, 'items' => []];
            }
            $groups[array_key_last($groups)]['items'][] = $item;
        }

        return $groups;
    }

    /** Un chiffre de panneau : le nombre seul (l'unité est dans le titre du panneau). */
    public static function panelValue(array $item): string
    {
        return self::text($item['value'], 'number');
    }

    /** Le texte en bas de chaque page. Le titre et la période sont déjà en haut. */
    public const FOOTER = 'PharmaCare';

    /**
     * La petite fiche en haut à droite, la même pour tous les fichiers :
     * Organisation, Structure, Type, Édité par, Édité le. Le rapport d'une
     * réception ou d'un inventaire donne ses propres lignes dans « facts ».
     *
     * @return array<string, string>
     */
    public static function facts(array $report): array
    {
        return [
            'Organisation' => $report['scope']['organization'],
            'Structure' => $report['scope']['label'],
            ...($report['facts'] ?? ['Type' => $report['period']['kind_label']]),
            'Édité par' => $report['generated_by'],
            'Édité le' => self::generatedOn($report),
        ];
    }

    /** La date du jour du rapport, en français. */
    public static function generatedOn(array $report): string
    {
        return \Carbon\CarbonImmutable::parse($report['generated_at'])->local()->format('d/m/Y');
    }

    // ---------------------------------------------------------------- CSV

    /**
     * Le CSV : point-virgule (Excel en français l'ouvre directement), UTF-8
     * avec BOM (pour les accents). Les nombres n'ont ni espace ni unité, avec une
     * virgule : Excel en français sait calculer avec (« 2.5 » devenait le 2 mai).
     * Un petit en-tête, puis chaque tableau.
     */
    private function csv(array $report): string
    {
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\u{FEFF}");
        $put = fn (array $row) => fputcsv($out, $row, ';', '"', '');
        $put(['PharmaCare', $report['title']]);
        $put([isset($report['facts']) ? 'Référence' : 'Période', $report['period']['label']]);
        // La même fiche que dans les autres fichiers, une ligne par information.
        foreach (self::facts($report) as $label => $value) {
            $put([$label, $value]);
        }
        if ($report['summary'] !== []) {
            $put([]);
            $put(['Chiffres clés']);
        }
        foreach (self::summaryGroups($report) as $group) {
            foreach ($group['items'] as $item) {
                // Le nom du groupe dit déjà l'unité : « Stock (en unités) ».
                $put([$group['title'], $item['label'], self::raw($item['value'])]);
            }
        }
        foreach ($report['sections'] as $section) {
            $put([]);
            $put([$section['title']]);
            $put(array_map(fn ($c) => $c['label'], $section['columns']));
            foreach ($section['rows'] as $row) {
                $put(array_map(fn ($c) => match (true) {
                    $c['type'] === 'date' => self::text($row[$c['key']] ?? null, 'date'),
                    self::isNumber($c) => self::raw($row[$c['key']] ?? null),
                    default => $row[$c['key']] ?? '',
                }, $section['columns']));
            }
            if ($section['totals']) {
                $put(array_map(fn ($c) => self::raw($section['totals'][$c['key']] ?? null), $section['columns']));
            }
        }
        rewind($out);
        $content = stream_get_contents($out);
        fclose($out);

        return $content;
    }

    /** Un nombre pour le CSV : « 2,5 » (virgule, sans espace). Un mot reste un mot. */
    private static function raw(mixed $value): string
    {
        return is_int($value) || is_float($value) ? str_replace('.', ',', (string) round($value, 4)) : (string) $value;
    }

    // ---------------------------------------------------------------- Excel

    /** Le classeur Excel : une feuille par rapport, aux couleurs de la charte. */
    private function xlsx(array $report): string
    {
        $book = new Spreadsheet;
        $book->getProperties()->setCreator('PharmaCare')->setTitle($report['title'])->setSubject($report['period']['label']);
        $book->getDefaultStyle()->getFont()->setName('Inter')->setSize(10.5)->getColor()->setRGB(self::INK);
        // Tout le texte centré en hauteur dans sa case.
        $book->getDefaultStyle()->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
        $sheet = $book->getActiveSheet();
        $sheet->setTitle(mb_substr($report['title'], 0, 31));
        $sheet->setShowGridlines(false);
        $width = max(4, count($report['summary']), ...array_map(fn ($s) => count($s['columns']), $report['sections']));
        $last = $this->col($width);

        // L'en-tête : le logo, le nom, « Rapport · date ».
        $logo = public_path('images/pharmacare-logo-rapport.png');
        if (is_file($logo)) {
            $drawing = new Drawing;
            $drawing->setPath($logo)->setHeight(40)->setCoordinates('A1')->setOffsetX(2)->setOffsetY(4)->setWorksheet($sheet);
        }
        // Une seule ligne d'en-tête, assez haute pour le logo : tout y est centré.
        $sheet->getRowDimension(1)->setRowHeight(34);
        // « PharmaCare » juste à droite du logo (le retrait laisse la place à l'image).
        // Le nom comme sur la page de connexion : « Pharma » orange, « Care » vert.
        $name = new \PhpOffice\PhpSpreadsheet\RichText\RichText;
        $name->createTextRun('Pharma')->getFont()->setBold(true)->setSize(15)->setName('Inter')->getColor()->setRGB(self::ORANGE);
        $name->createTextRun('Care')->getFont()->setBold(true)->setSize(15)->setName('Inter')->getColor()->setRGB(self::CARE);
        $sheet->setCellValue('A1', $name);
        $sheet->getStyle('A1')->getAlignment()->setIndent(4);
        // Comme le modèle du porteur : ni date à droite ni filet sous l'en-tête.
        $row = 3;
        // Le titre et la période à gauche, la fiche d'identité à droite.
        // Le titre occupe deux lignes (il est grand) ; la fiche à droite garde des lignes égales.
        $sheet->mergeCells('A'.$row.':'.$this->col(max(2, $width - 2)).($row + 1));
        $sheet->setCellValue('A'.$row, $report['title']);
        $sheet->getStyle('A'.$row)->getFont()->setBold(true)->setSize(18)->setName('Poppins');
        $sheet->setCellValue('A'.($row + 2), $report['period']['label']);
        $sheet->getStyle('A'.($row + 2))->getFont()->setBold(true)->setSize(12)->setName('Poppins')->getColor()->setRGB(self::ORANGE);
        $labelColumn = $this->col($width - 1);
        foreach (self::facts($report) as $label => $value) {
            $sheet->setCellValue($labelColumn.$row, $label);
            $sheet->setCellValueExplicit($last.$row, (string) $value, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->getStyle($labelColumn.$row)->getFont()->setSize(9.5)->getColor()->setRGB(self::GREY);
            $sheet->getStyle($last.$row)->getFont()->setSize(9.5)->setBold(true);
            $sheet->getRowDimension($row)->setRowHeight(16);
            $row++;
        }
        $row++;

        // Les panneaux de chiffres clés : titre bleu centré, nombre en grand,
        // nom dessous, sur fond clair ; un trait blanc sépare les panneaux.
        $column = 1;
        foreach (self::summaryGroups($report) as $group) {
            $from = $this->col($column);
            $to = $this->col($column + count($group['items']) - 1);
            if ($from !== $to) {
                $sheet->mergeCells($from.$row.':'.$to.$row);
            }
            $sheet->setCellValue($from.$row, $group['title']);
            $sheet->getStyle($from.$row)->getFont()->setBold(true)->setSize(12)->getColor()->setRGB(self::BLUE);
            foreach ($group['items'] as $item) {
                $letter = $this->col($column);
                $sheet->setCellValue($letter.($row + 1), $item['value']);
                $sheet->getStyle($letter.($row + 1))->getNumberFormat()->setFormatCode($this->quantityCode($item['value']));
                $sheet->getStyle($letter.($row + 1))->getFont()->setBold(true)->setSize(16);
                $sheet->setCellValue($letter.($row + 2), $item['label']);
                $sheet->getStyle($letter.($row + 2))->getFont()->setSize(9)->getColor()->setRGB(self::GREY);
                $column++;
            }
            $box = $sheet->getStyle($from.$row.':'.$to.($row + 2));
            $box->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::PANEL);
            $box->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setWrapText(true);
            $box->getBorders()->getLeft()->setBorderStyle(Border::BORDER_THICK)->getColor()->setRGB('FFFFFF');
        }
        $sheet->getRowDimension($row)->setRowHeight(22);
        $sheet->getRowDimension($row + 1)->setRowHeight(26);
        $sheet->getRowDimension($row + 2)->setRowHeight(24);
        $row += 4;

        // Les tableaux.
        foreach ($report['sections'] as $section) {
            $sheet->setCellValue('A'.$row, $section['title']);
            $sheet->getStyle('A'.$row)->getFont()->setBold(true)->setSize(14)->getColor()->setRGB(self::FOREST);
            $sheet->getRowDimension($row)->setRowHeight(22);
            $row++;
            $end = $this->col(count($section['columns']));
            if ($section['rows'] === []) {
                // Le message « aucun… » dans un bandeau clair, sans en-tête de tableau.
                $sheet->mergeCells('A'.$row.':'.$last.$row);
                $sheet->setCellValue('A'.$row, $section['empty']);
                $sheet->getStyle('A'.$row)->getFont()->getColor()->setRGB(self::GREY);
                $sheet->getStyle('A'.$row)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::PANEL);
                $sheet->getStyle('A'.$row)->getAlignment()->setIndent(1);
                $sheet->getRowDimension($row)->setRowHeight(24);
                $row += 3;

                continue;
            }
            foreach ($section['columns'] as $i => $column) {
                $sheet->setCellValue($this->col($i + 1).$row, $column['label']);
            }
            $head = $sheet->getStyle('A'.$row.':'.$end.$row);
            $head->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
            $head->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::BLUE);
            // Même hauteur que dans le fichier du téléphone.
            $sheet->getRowDimension($row)->setRowHeight(22);
            $first = ++$row;
            foreach ($section['rows'] as $index => $line) {
                foreach ($section['columns'] as $i => $column) {
                    $value = $line[$column['key']] ?? null;
                    $cell = $this->col($i + 1).$row;
                    if ($column['type'] === 'date' && $value) {
                        $sheet->setCellValue($cell, \PhpOffice\PhpSpreadsheet\Shared\Date::PHPToExcel(strtotime($value.' 12:00:00')));
                        $sheet->getStyle($cell)->getNumberFormat()->setFormatCode('dd/mm/yyyy');
                        $sheet->getStyle($cell)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
                    } else {
                        $sheet->setCellValueExplicit($cell, $value ?? '', in_array($column['type'], ['quantity', 'number', 'money'], true) && $value !== null ? \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC : \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                        $this->numberFormat($sheet, $cell, $column['type'], $value);
                    }
                }
                // Une fine ligne grise sous chaque rangée, aucun trait vertical.
                $sheet->getStyle('A'.$row.':'.$end.$row)->getBorders()->getBottom()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB(self::BORDER);
                $sheet->getRowDimension($row)->setRowHeight(18);
                $row++;
            }
            if ($section['totals'] && $section['rows'] !== []) {
                foreach ($section['columns'] as $i => $column) {
                    $letter = $this->col($i + 1);
                    if (in_array($column['type'], ['quantity', 'money'], true) && array_key_exists($column['key'], $section['totals'])) {
                        // Une vraie formule : le total reste juste si on change une ligne.
                        $sheet->setCellValue($letter.$row, '=SUM('.$letter.$first.':'.$letter.($row - 1).')');
                        $this->numberFormat($sheet, $letter.$row, $column['type'], $section['totals'][$column['key']]);
                    } elseif (isset($section['totals'][$column['key']])) {
                        $sheet->setCellValue($letter.$row, $section['totals'][$column['key']]);
                    }
                }
                // Le total : en gras sur fond clair, sans trait noir.
                $total = $sheet->getStyle('A'.$row.':'.$end.$row);
                $total->getFont()->setBold(true);
                $total->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::PANEL);
                $sheet->getRowDimension($row)->setRowHeight(18);
                $row++;
            }
            // Chiffres à droite, textes et dates à gauche, titres compris ; un petit
            // retrait évite que deux colonnes voisines se touchent.
            foreach ($section['columns'] as $i => $column) {
                $letter = $this->col($i + 1);
                $sheet->getStyle($letter.($first - 1).':'.$letter.($row - 1))->getAlignment()
                    ->setHorizontal(self::isNumber($column) ? Alignment::HORIZONTAL_RIGHT : Alignment::HORIZONTAL_LEFT)->setIndent(1);
            }
            $sheet->setAutoFilter('A'.($first - 1).':'.$end.max($first - 1, $row - 1 - ($section['totals'] ? 1 : 0)));
            $row += 2;
        }

        // Pas de bandeau : le pied gris de chaque page imprimée suffit (modèle du porteur).

        // Largeurs et impression : A4 paysage, tenir en largeur, en-tête répété.
        // Chaque colonne prend la largeur de son texte le plus long (entre 12 et 45).
        $widths = array_fill(1, $width, 12);
        foreach ($report['sections'] as $section) {
            foreach ($section['columns'] as $i => $column) {
                $longest = mb_strlen($column['label']);
                foreach ($section['rows'] as $line) {
                    $longest = max($longest, mb_strlen(self::text($line[$column['key']] ?? null, $column['type'])));
                }
                $widths[$i + 1] = min(45, max($widths[$i + 1], $longest + 5));
            }
        }
        // Les panneaux aussi : un grand nombre (16 pt) prend presque deux fois plus de
        // place, sinon Excel écrit « ###### » ; le titre doit tenir au-dessus.
        $at = 1;
        foreach (self::summaryGroups($report) as $group) {
            $share = (int) ceil((mb_strlen($group['title']) * 1.4 + 3) / count($group['items']));
            foreach ($group['items'] as $item) {
                $widths[$at] = max($widths[$at] ?? 12, $share, (int) ceil(mb_strlen(self::panelValue($item)) * 1.9 + 3));
                $at++;
            }
        }
        foreach ($widths as $i => $size) {
            $sheet->getColumnDimension($this->col($i))->setWidth($size);
        }
        $sheet->getPageSetup()->setOrientation(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE)->setPaperSize(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_A4)->setFitToWidth(1)->setFitToHeight(0);
        $sheet->getHeaderFooter()->setOddFooter('&L&9&K6B7280'.self::FOOTER.'&R&9&K6B7280Page &P / &N');

        $stream = fopen('php://temp', 'r+');
        (new Xlsx($book))->save($stream);
        rewind($stream);
        $content = stream_get_contents($stream);
        fclose($stream);

        return $content;
    }

    /**
     * Le format d'affichage des nombres dans Excel. On écrit « #,##0 » :
     * Excel le montre avec le séparateur de la langue de l'ordinateur
     * (« 12 500 » en français).
     */
    private function numberFormat($sheet, string $cell, string $type, mixed $value = null): void
    {
        $code = match ($type) {
            'money' => '#,##0" FCFA"',
            'quantity', 'number' => $this->quantityCode($value),
            default => null,
        };
        if ($code) {
            $sheet->getStyle($cell)->getNumberFormat()->setFormatCode($code);
            $sheet->getStyle($cell)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        }
    }

    /** « 12 500 » pour un nombre entier, « 2,50 » sinon (jamais « 240, »). */
    private function quantityCode(mixed $value): string
    {
        return is_numeric($value) && fmod((float) $value, 1.0) !== 0.0 ? '#,##0.00' : '#,##0';
    }

    /** La lettre d'une colonne : 1 → A, 27 → AA. */
    private function col(int $index): string
    {
        return \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($index);
    }

    // ---------------------------------------------------------------- Word

    /**
     * Le document Word, écrit à la main (un .docx est un petit dossier zippé de
     * fichiers XML). A4 paysage, en-tête avec le logo et pied Vert Forêt sur
     * chaque page.
     */
    private function docx(array $report): string
    {
        $logo = public_path('images/pharmacare-logo-rapport.png');
        $hasLogo = is_file($logo);
        // Les tailles suivent la charte (en demi-points Word) : jamais moins de 9 pt.
        $none = '<w:tblBorders><w:top w:val="nil"/><w:left w:val="nil"/><w:bottom w:val="nil"/><w:right w:val="nil"/><w:insideH w:val="nil"/><w:insideV w:val="nil"/></w:tblBorders>';

        // 1. Le titre et la période à gauche, la fiche d'identité à droite.
        $facts = '';
        foreach (self::facts($report) as $label => $value) {
            $facts .= '<w:tr><w:tc><w:tcPr><w:tcW w:w="1500" w:type="dxa"/></w:tcPr>'.$this->p($label, ['size' => 19, 'color' => self::GREY, 'after' => 20]).'</w:tc>'
                .'<w:tc><w:tcPr><w:tcW w:w="3700" w:type="dxa"/></w:tcPr>'.$this->p((string) $value, ['size' => 19, 'bold' => true, 'after' => 20]).'</w:tc></w:tr>';
        }
        $body = '<w:tbl><w:tblPr><w:tblW w:w="'.self::PAGE.'" w:type="dxa"/>'.$none.'<w:tblLayout w:type="fixed"/><w:tblCellMar><w:left w:w="0" w:type="dxa"/><w:right w:w="0" w:type="dxa"/></w:tblCellMar></w:tblPr>'
            .'<w:tblGrid><w:gridCol w:w="'.(self::PAGE - 5200).'"/><w:gridCol w:w="5200"/></w:tblGrid><w:tr>'
            .'<w:tc><w:tcPr><w:tcW w:w="'.(self::PAGE - 5200).'" w:type="dxa"/></w:tcPr>'
            .$this->p($report['title'], ['size' => 36, 'bold' => true, 'font' => 'Poppins', 'after' => 0])
            .$this->p($report['period']['label'], ['size' => 24, 'bold' => true, 'font' => 'Poppins', 'color' => self::ORANGE, 'after' => 0]).'</w:tc>'
            .'<w:tc><w:tcPr><w:tcW w:w="5200" w:type="dxa"/></w:tcPr><w:tbl><w:tblPr><w:tblW w:w="5200" w:type="dxa"/>'.$none.'<w:tblLayout w:type="fixed"/><w:tblCellMar><w:left w:w="0" w:type="dxa"/><w:right w:w="0" w:type="dxa"/></w:tblCellMar></w:tblPr><w:tblGrid><w:gridCol w:w="1500"/><w:gridCol w:w="3700"/></w:tblGrid>'.$facts.'</w:tbl>'
            .$this->p('', ['after' => 0, 'size' => 4]).'</w:tc></w:tr></w:tbl>'
            .$this->p('', ['after' => 200, 'size' => 4]);

        // 2. Les panneaux de chiffres clés.
        $body .= $this->panels($report);

        // 3. Les sections.
        foreach ($report['sections'] as $section) {
            $body .= $this->p($section['title'], ['size' => 28, 'bold' => true, 'color' => self::FOREST, 'before' => 320, 'after' => 120]);
            if ($section['rows'] === []) {
                // Le message « aucun… » dans un bandeau clair.
                $body .= '<w:tbl><w:tblPr><w:tblW w:w="'.self::PAGE.'" w:type="dxa"/>'.$none.'<w:tblCellMar><w:top w:w="110" w:type="dxa"/><w:left w:w="200" w:type="dxa"/><w:bottom w:w="110" w:type="dxa"/></w:tblCellMar></w:tblPr><w:tr><w:tc><w:tcPr><w:tcW w:w="'.self::PAGE.'" w:type="dxa"/><w:shd w:val="clear" w:color="auto" w:fill="'.self::PANEL.'"/></w:tcPr>'
                    .$this->p($section['empty'], ['size' => 21, 'color' => self::GREY, 'after' => 0]).'</w:tc></w:tr></w:tbl>';

                continue;
            }
            $body .= $this->table($section);
        }

        // L'en-tête de chaque page : le logo et « PharmaCare », rien d'autre.
        $header = '<w:p><w:pPr><w:spacing w:after="0"/></w:pPr>'.($hasLogo ? $this->image() : '')
            .'<w:r><w:rPr><w:position w:val="17"/></w:rPr><w:t xml:space="preserve">  </w:t></w:r>'
            // Le nom comme sur la page de connexion : « Pharma » orange, « Care » vert.
            .str_replace('<w:rPr>', '<w:rPr><w:position w:val="17"/>', $this->run('Pharma', ['size' => 30, 'bold' => true, 'color' => self::ORANGE]).$this->run('Care', ['size' => 30, 'bold' => true, 'color' => self::CARE])).'</w:p>';
        // Le pied de chaque page : texte gris, « Page X / N » à droite.
        $grey = '<w:rPr><w:color w:val="'.self::GREY.'"/><w:sz w:val="18"/></w:rPr>';
        $field = fn (string $name) => '<w:r>'.$grey.'<w:fldChar w:fldCharType="begin"/></w:r><w:r>'.$grey.'<w:instrText xml:space="preserve"> '.$name.' </w:instrText></w:r><w:r>'.$grey.'<w:fldChar w:fldCharType="separate"/></w:r><w:r>'.$grey.'<w:t>1</w:t></w:r><w:r>'.$grey.'<w:fldChar w:fldCharType="end"/></w:r>';
        $footer = '<w:p><w:pPr><w:tabs><w:tab w:val="right" w:pos="'.self::PAGE.'"/></w:tabs><w:spacing w:before="0" w:after="0"/></w:pPr>'
            .$this->run(self::FOOTER, ['size' => 18, 'color' => self::GREY])
            .'<w:r>'.$grey.'<w:tab/><w:t xml:space="preserve">Page </w:t></w:r>'.$field('PAGE')
            .'<w:r>'.$grey.'<w:t xml:space="preserve"> / </w:t></w:r>'.$field('NUMPAGES').'</w:p>';

        $ns = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture"';
        $document = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document '.$ns.'><w:body>'.$body
            .'<w:sectPr><w:headerReference w:type="default" r:id="rIdHeader"/><w:footerReference w:type="default" r:id="rIdFooter"/>'
            .'<w:pgSz w:w="16838" w:h="11906" w:orient="landscape"/><w:pgMar w:top="1300" w:right="720" w:bottom="1000" w:left="720" w:header="400" w:footer="300" w:gutter="0"/></w:sectPr></w:body></w:document>';

        $zip = new ZipArchive;
        $path = tempnam(sys_get_temp_dir(), 'pcdocx');
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Default Extension="png" ContentType="image/png"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/><Override PartName="/word/fontTable.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.fontTable+xml"/><Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/><Override PartName="/word/header1.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.header+xml"/><Override PartName="/word/footer1.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.footer+xml"/><Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/></Relationships>');
        $zip->addFromString('docProps/core.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:title>'.$this->e($report['title']).'</dc:title><dc:creator>PharmaCare</dc:creator></cp:coreProperties>');
        $zip->addFromString('word/_rels/document.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rIdStyles" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/><Relationship Id="rIdFonts" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/fontTable" Target="fontTable.xml"/><Relationship Id="rIdHeader" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/header" Target="header1.xml"/><Relationship Id="rIdFooter" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/footer" Target="footer1.xml"/></Relationships>');
        $zip->addFromString('word/_rels/header1.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.($hasLogo ? '<Relationship Id="rIdLogo" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/logo.png"/>' : '').'</Relationships>');
        $zip->addFromString('word/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Inter" w:hAnsi="Inter" w:cs="Arial"/><w:color w:val="'.self::INK.'"/><w:sz w:val="21"/><w:lang w:val="fr-FR"/></w:rPr></w:rPrDefault><w:pPrDefault><w:pPr><w:spacing w:after="80" w:line="259" w:lineRule="auto"/></w:pPr></w:pPrDefault></w:docDefaults></w:styles>');
        // Si Inter ou Poppins ne sont pas installées, Word prend une police sans empattement (Arial).
        $zip->addFromString('word/fontTable.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:fonts xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:font w:name="Inter"><w:altName w:val="Arial"/><w:panose1 w:val="020B0502030000000004"/><w:charset w:val="00"/><w:family w:val="swiss"/><w:pitch w:val="variable"/></w:font><w:font w:name="Poppins"><w:altName w:val="Arial"/><w:panose1 w:val="00000800000000000000"/><w:charset w:val="00"/><w:family w:val="swiss"/><w:pitch w:val="variable"/></w:font></w:fonts>');
        $zip->addFromString('word/document.xml', $document);
        $zip->addFromString('word/header1.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:hdr '.$ns.'>'.$header.'</w:hdr>');
        $zip->addFromString('word/footer1.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:ftr '.$ns.'>'.$footer.'</w:ftr>');
        if ($hasLogo) {
            $zip->addFile($logo, 'word/media/logo.png');
        }
        $zip->close();
        $content = file_get_contents($path);
        @unlink($path);

        return $content;
    }

    /**
     * Les panneaux de chiffres clés (modèle du porteur) : un panneau clair par
     * groupe, son titre en bleu, puis chaque nombre en grand avec son nom
     * dessous. Une fine colonne blanche sépare les panneaux.
     */
    private function panels(array $report): string
    {
        $groups = self::summaryGroups($report);
        $gap = 300;
        $count = max(1, count($report['summary']));
        $cell = intdiv(self::PAGE - $gap * (count($groups) - 1), $count);
        $fill = '<w:shd w:val="clear" w:color="auto" w:fill="'.self::PANEL.'"/>';
        $none = '<w:tblBorders><w:top w:val="nil"/><w:left w:val="nil"/><w:bottom w:val="nil"/><w:right w:val="nil"/><w:insideH w:val="nil"/><w:insideV w:val="nil"/></w:tblBorders>';
        $grid = '';
        $titles = $values = $labels = '';
        foreach ($groups as $index => $group) {
            if ($index > 0) {
                $grid .= '<w:gridCol w:w="'.$gap.'"/>';
                $space = '<w:tc><w:tcPr><w:tcW w:w="'.$gap.'" w:type="dxa"/></w:tcPr><w:p><w:pPr><w:spacing w:after="0"/></w:pPr></w:p></w:tc>';
                $titles .= $space;
                $values .= $space;
                $labels .= $space;
            }
            $span = count($group['items']);
            $titles .= '<w:tc><w:tcPr><w:tcW w:w="'.($cell * $span).'" w:type="dxa"/>'.($span > 1 ? '<w:gridSpan w:val="'.$span.'"/>' : '').$fill.'</w:tcPr>'
                .$this->p($group['title'], ['size' => 24, 'bold' => true, 'color' => self::BLUE, 'align' => 'center', 'before' => 100, 'after' => 40]).'</w:tc>';
            foreach ($group['items'] as $item) {
                $grid .= '<w:gridCol w:w="'.$cell.'"/>';
                $values .= '<w:tc><w:tcPr><w:tcW w:w="'.$cell.'" w:type="dxa"/>'.$fill.'</w:tcPr>'.$this->p(self::panelValue($item), ['size' => 32, 'bold' => true, 'align' => 'center', 'after' => 0]).'</w:tc>';
                $labels .= '<w:tc><w:tcPr><w:tcW w:w="'.$cell.'" w:type="dxa"/>'.$fill.'</w:tcPr>'.$this->p($item['label'], ['size' => 18, 'color' => self::GREY, 'align' => 'center', 'after' => 120]).'</w:tc>';
            }
        }

        return '<w:tbl><w:tblPr><w:tblW w:w="'.self::PAGE.'" w:type="dxa"/>'.$none.'<w:tblLayout w:type="fixed"/><w:tblCellMar><w:left w:w="60" w:type="dxa"/><w:right w:w="60" w:type="dxa"/></w:tblCellMar></w:tblPr>'
            .'<w:tblGrid>'.$grid.'</w:tblGrid>'
            .'<w:tr><w:trPr><w:cantSplit/></w:trPr>'.$titles.'</w:tr><w:tr><w:trPr><w:cantSplit/></w:trPr>'.$values.'</w:tr><w:tr><w:trPr><w:cantSplit/></w:trPr>'.$labels.'</w:tr></w:tbl>';
    }

    /**
     * Un tableau de données : en-tête Bleu Soin, de fines lignes grises entre
     * les rangées (aucun trait vertical), ligne « Total » sur fond clair.
     */
    private function table(array $section): string
    {
        $line = '<w:tblBorders><w:top w:val="nil"/><w:left w:val="nil"/><w:bottom w:val="nil"/><w:right w:val="nil"/><w:insideH w:val="single" w:sz="4" w:color="'.self::BORDER.'"/><w:insideV w:val="nil"/></w:tblBorders>';
        $xml = '<w:tbl><w:tblPr><w:tblW w:w="'.self::PAGE.'" w:type="dxa"/>'.$line.'<w:tblCellMar><w:top w:w="90" w:type="dxa"/><w:left w:w="200" w:type="dxa"/><w:bottom w:w="90" w:type="dxa"/><w:right w:w="200" w:type="dxa"/></w:tblCellMar></w:tblPr>';
        $xml .= '<w:tr><w:trPr><w:tblHeader/></w:trPr>';
        foreach ($section['columns'] as $column) {
            $xml .= '<w:tc><w:tcPr><w:shd w:val="clear" w:color="auto" w:fill="'.self::BLUE.'"/><w:vAlign w:val="center"/></w:tcPr>'.$this->p($column['label'], ['size' => 20, 'bold' => true, 'color' => 'FFFFFF', 'after' => 0, 'align' => self::isNumber($column) ? 'right' : 'left']).'</w:tc>';
        }
        $xml .= '</w:tr>';
        foreach ($section['rows'] as $line) {
            $xml .= '<w:tr><w:trPr><w:cantSplit/></w:trPr>';
            foreach ($section['columns'] as $column) {
                $xml .= '<w:tc><w:tcPr><w:vAlign w:val="center"/></w:tcPr>'.$this->p(self::text($line[$column['key']] ?? null, $column['type']), ['size' => 20, 'after' => 0, 'align' => self::isNumber($column) ? 'right' : 'left']).'</w:tc>';
            }
            $xml .= '</w:tr>';
        }
        if ($section['totals']) {
            $xml .= '<w:tr><w:trPr><w:cantSplit/></w:trPr>';
            foreach ($section['columns'] as $column) {
                $value = $section['totals'][$column['key']] ?? null;
                $text = $value === null ? '' : (is_string($value) ? $value : self::text($value, $column['type']));
                $xml .= '<w:tc><w:tcPr><w:shd w:val="clear" w:color="auto" w:fill="'.self::PANEL.'"/><w:vAlign w:val="center"/></w:tcPr>'.$this->p($text, ['size' => 20, 'bold' => true, 'after' => 0, 'align' => self::isNumber($column) ? 'right' : 'left']).'</w:tc>';
            }
            $xml .= '</w:tr>';
        }

        return $xml.'</w:tbl>';
    }

    /** Vrai pour les colonnes de chiffres (alignées à droite). */
    public static function isNumber(array $column): bool
    {
        return in_array($column['type'], ['quantity', 'number', 'money', 'percent'], true);
    }

    /** Un paragraphe Word. */
    private function p(string $text, array $o = []): string
    {
        $ppr = '<w:pPr><w:spacing w:before="'.($o['before'] ?? 0).'" w:after="'.($o['after'] ?? 80).'"/>'.(isset($o['align']) ? '<w:jc w:val="'.$o['align'].'"/>' : '').'</w:pPr>';

        return '<w:p>'.$ppr.($text === '' ? '' : $this->run($text, $o)).'</w:p>';
    }

    /** Un morceau de texte Word avec son style. */
    private function run(string $text, array $o = []): string
    {
        $rpr = (isset($o['font']) ? '<w:rFonts w:ascii="'.$o['font'].'" w:hAnsi="'.$o['font'].'"/>' : '')
            .($o['bold'] ?? false ? '<w:b/>' : '').($o['italic'] ?? false ? '<w:i/>' : '')
            .(isset($o['color']) ? '<w:color w:val="'.$o['color'].'"/>' : '')
            .(isset($o['size']) ? '<w:sz w:val="'.$o['size'].'"/>' : '');

        return '<w:r><w:rPr>'.$rpr.'</w:rPr><w:t xml:space="preserve">'.$this->e($text).'</w:t></w:r>';
    }

    /** Le logo dans l'en-tête Word : 30 points de haut, comme dans tous les fichiers. */
    private function image(): string
    {
        $size = 381000;

        return '<w:r><w:drawing><wp:inline distT="0" distB="0" distL="0" distR="0"><wp:extent cx="'.$size.'" cy="'.$size.'"/><wp:docPr id="1" name="Logo PharmaCare"/>'
            .'<a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture"><pic:pic><pic:nvPicPr><pic:cNvPr id="1" name="logo.png"/><pic:cNvPicPr/></pic:nvPicPr>'
            .'<pic:blipFill><a:blip r:embed="rIdLogo"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill>'
            .'<pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="'.$size.'" cy="'.$size.'"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr></pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r>';
    }

    /** Protège le texte pour le XML. */
    private function e(string $text): string
    {
        return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
