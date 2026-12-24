<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\Product;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as XlsxReader;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx as XlsxWriter;
use Throwable;
use ZipArchive;

/**
 * Le fichier Excel des produits. Une ligne = un produit et UN de ses liens.
 * Un produit utile à deux niveaux est donc écrit sur deux lignes.
 */
class ProductSpreadsheetService
{
    /** Les colonnes, dans l'ordre du fichier : nom technique => titre écrit dans Excel. */
    public const COLUMNS = [
        'code' => 'Code', 'name' => 'Désignation', 'packaging' => 'Conditionnement', 'generic_name' => 'DCI',
        'product_type' => 'Type', 'strength' => 'Dosage', 'barcode' => 'Code-barres',
        'care_level_id' => 'Niveau de soins', 'target_population_id' => 'Population', 'pathology_id' => 'Pathologie',
    ];

    public const MAX_ROWS = 2000;

    /** Un fichier Excel est un zip : ouvert, il ne doit pas dépasser cette taille. */
    private const MAX_OPENED_BYTES = 40 * 1024 * 1024;

    public function __construct(private readonly ProductCatalogService $catalog) {}

    /**
     * Lit le fichier et dit ce qui se passerait, sans rien enregistrer.
     *
     * @return array{products: Collection, errors: list<array{row: int, message: string}>, created: int, updated: int, links: int}
     */
    public function preview(Organization $organization, string $path): array
    {
        $errors = [];
        $products = collect();
        $choices = $this->choicesByName($organization);
        $existing = $organization->products()->withTrashed()->get()->keyBy(fn (Product $product) => Str::lower($product->code));
        $barcodes = [];

        foreach ($this->rows($path) as $number => $row) {
            $problems = [];
            foreach ($row as $column => $value) {
                if ($value === false) {
                    $problems[] = 'la colonne « '.self::COLUMNS[$column].' » contient une formule : écrivez la valeur';
                    $row[$column] = null;
                }
            }
            $key = Str::lower((string) $row['code']);
            $known = $existing->get($key);
            $before = $products->get($key);

            // Le type s'écrit en français (« Médicament ») ou avec son code (« medicine »).
            $type = $row['product_type'] === null ? null : ($choices['type'][$this->plain($row['product_type'])] ?? false);
            if ($type === false) {
                $problems[] = "type inconnu : « {$row['product_type']} »";
            }
            $link = $this->link($row, $choices, $problems);

            // Une case vide ne change rien à un produit qui existe déjà.
            $data = array_filter([
                'code' => $known?->code ?? $row['code'], 'name' => $row['name'], 'packaging' => $row['packaging'],
                'generic_name' => $row['generic_name'], 'product_type' => $type ?: null, 'strength' => $row['strength'],
            ], fn ($value) => $value !== null);
            foreach ($before['data'] ?? [] as $column => $value) {
                if ($column !== 'code' && isset($data[$column]) && $data[$column] !== $value) {
                    $problems[] = 'la colonne « '.self::COLUMNS[$column].' » change d’une ligne à l’autre pour ce produit';
                }
            }
            // Les lignes suivantes du même produit peuvent ne répéter que le code.
            $data = [...($before['data'] ?? []), ...$data];
            $full = [...($known?->only(['name', 'product_type']) ?? []), ...$data];
            $rules = array_intersect_key($this->catalog->rules($organization, $known), array_flip(['code', 'name', 'packaging', 'generic_name', 'product_type', 'strength']));
            if ($type === false) {
                unset($rules['product_type']);
            }
            $titles = array_map(fn ($title) => "« $title »", self::COLUMNS);
            array_push($problems, ...Validator::make($full, $rules, $this->catalog->messages(), $titles)->errors()->all());
            if ($known?->trashed()) {
                $problems[] = 'ce produit est archivé : restaurez-le d’abord';
            }

            if ($row['barcode'] !== null) {
                $owner = $barcodes[$row['barcode']] ??= $key;
                if ($owner !== $key || $this->catalog->codeIsTaken($organization, 'barcode', $row['barcode'], $known)) {
                    $problems[] = "le code-barres « {$row['barcode']} » appartient déjà à un autre produit";
                } elseif (isset($before['barcode']) && $before['barcode'] !== $row['barcode']) {
                    $problems[] = 'un seul code-barres par produit';
                }
            }

            foreach (array_unique($problems) as $problem) {
                $errors[] = ['row' => $number, 'message' => Str::ucfirst($problem)];
            }
            if ($key !== '') {
                $products->put($key, [
                    'product' => $known,
                    'data' => $data,
                    'barcode' => $row['barcode'] ?? $before['barcode'] ?? null,
                    'links' => collect($before['links'] ?? [])->when($link['care_level_id'], fn (Collection $links) => $links->push($link))->unique()->values(),
                ]);
            }
        }
        if ($products->isEmpty() && $errors === []) {
            $errors[] = ['row' => 2, 'message' => 'Le fichier ne contient aucun produit.'];
        }

        return [
            'products' => $products,
            'errors' => $errors,
            'created' => $products->whereNull('product')->count(),
            'updated' => $products->whereNotNull('product')->count(),
            'links' => $products->sum(fn (array $line) => $line['links']->count()),
        ];
    }

    /**
     * Enregistre le fichier : tout, ou rien si une seule ligne est fausse.
     * Rien n'est jamais supprimé.
     *
     * @return array{created: int, updated: int, links: int}
     */
    public function import(Organization $organization, string $path): array
    {
        return DB::transaction(function () use ($organization, $path): array {
            // On relit tout : la situation a pu changer depuis l'aperçu.
            $preview = $this->preview($organization, $path);
            if ($preview['errors'] !== []) {
                throw ValidationException::withMessages(['file' => 'Le fichier contient des erreurs : rien n’a été enregistré.']);
            }
            $added = 0;
            foreach ($preview['products'] as $line) {
                $product = $this->catalog->save($organization, $line['data'], $line['product']);
                if ($line['barcode'] !== null && ! $product->codes->where('code_type', 'barcode')->contains('value', $line['barcode'])) {
                    // On ajoute le code-barres ; les anciens codes du produit restent valables.
                    $product->codes()->create(['code_type' => 'barcode', 'value' => $line['barcode'], 'is_primary' => $product->codes->isEmpty()]);
                }
                $added += $this->catalog->addLinks($product, $line['links']);
            }

            return ['created' => $preview['created'], 'updated' => $preview['updated'], 'links' => $added];
        });
    }

    /** Fabrique le fichier : vide pour servir de modèle, ou rempli avec les produits actuels. */
    public function export(Organization $organization, bool $withProducts): string
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('Produits');
        $this->write($sheet, 1, array_values(self::COLUMNS));
        $line = 2;
        $products = $withProducts
            ? $organization->products()->with(['codes', 'standardLinks.careLevel', 'standardLinks.targetPopulation', 'standardLinks.pathology'])->orderBy('name')->get()
            : [];
        foreach ($products as $product) {
            $start = [
                $product->code, $product->name, $product->packaging, $product->generic_name,
                ProductCatalogService::TYPES[$product->product_type] ?? $product->product_type,
                $product->strength, $product->codes->firstWhere('code_type', 'barcode')?->value,
            ];
            foreach ($product->standardLinks->isEmpty() ? [null] : $product->standardLinks as $link) {
                $this->write($sheet, $line++, [...$start, $link?->careLevel?->name, $link?->targetPopulation?->name, $link?->pathology?->name]);
            }
        }

        // La deuxième feuille montre les mots acceptés, pour les copier sans faute.
        $help = $book->createSheet()->setTitle('Choix possibles');
        $choices = $this->catalog->choices($organization);
        $lists = ['Type' => array_values(ProductCatalogService::TYPES)];
        foreach (ProductCatalogService::LINK_FIELDS as $field => $list) {
            $lists[self::COLUMNS[$field]] = collect($choices[$list] ?? [])->pluck('name')->all();
        }
        $this->write($help, 1, array_keys($lists));
        for ($i = 0; $i < max(array_map('count', $lists)); $i++) {
            $this->write($help, $i + 2, array_map(fn (array $values) => $values[$i] ?? null, array_values($lists)));
        }
        foreach ([$sheet, $help] as $page) {
            $last = $page->getHighestColumn();
            $page->getStyle("A1:{$last}1")->getFont()->setBold(true);
            $page->freezePane('A2');
            for ($i = 1; $i <= Coordinate::columnIndexFromString($last); $i++) {
                $page->getColumnDimensionByColumn($i)->setAutoSize(true);
            }
        }
        $book->setActiveSheetIndex(0);
        $path = tempnam(sys_get_temp_dir(), 'produits');
        (new XlsxWriter($book))->save($path);
        $book->disconnectWorksheets();

        return $path;
    }

    /** Retrouve le niveau, la population et la pathologie d'une ligne. */
    private function link(array $row, array $choices, array &$problems): array
    {
        $link = [];
        foreach (ProductCatalogService::LINK_FIELDS as $field => $list) {
            $link[$field] = $row[$field] === null ? null : ($choices[$list][$this->plain($row[$field])] ?? null);
            if ($row[$field] !== null && $link[$field] === null) {
                $problems[] = '« '.self::COLUMNS[$field]." » : « {$row[$field]} » n’est pas dans la liste des choix possibles";
            }
        }
        if ($row['care_level_id'] === null && ($row['target_population_id'] !== null || $row['pathology_id'] !== null)) {
            $problems[] = 'indiquez aussi le niveau de soins';
        }

        return $link;
    }

    /** Écrit une ligne en TEXTE : une valeur qui commence par « = » ne devient jamais une formule. */
    private function write(Worksheet $sheet, int $line, array $values): void
    {
        foreach ($values as $index => $value) {
            if ($value !== null && $value !== '') {
                $sheet->setCellValueExplicit([$index + 1, $line], (string) $value, DataType::TYPE_STRING);
            }
        }
    }

    /**
     * Les lignes du fichier. Une case vide donne null, une formule donne false.
     *
     * @return array<int, array<string, string|false|null>>
     */
    private function rows(string $path): array
    {
        $this->mustBeReasonable($path);
        try {
            $reader = new XlsxReader;
            $reader->setReadDataOnly(true);
            $reader->setLoadSheetsOnly($reader->listWorksheetNames($path)[0]);
            // On ne lit pas plus loin que la limite, même si le fichier est immense.
            $reader->setReadFilter(new class(self::MAX_ROWS + 2) implements IReadFilter
            {
                public function __construct(private readonly int $lastRow) {}

                /** Lit seulement les premières lignes et colonnes, pour ne pas remplir la mémoire. */
                public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
                {
                    return $row <= $this->lastRow && Coordinate::columnIndexFromString($columnAddress) <= 30;
                }
            });
            $sheet = $reader->load($path)->getActiveSheet();
        } catch (Throwable) {
            throw ValidationException::withMessages(['file' => 'Ce fichier Excel est illisible. Enregistrez-le de nouveau au format .xlsx.']);
        }
        if ($sheet->getHighestDataRow() > self::MAX_ROWS + 1) {
            throw ValidationException::withMessages(['file' => 'Le fichier dépasse '.self::MAX_ROWS.' lignes : coupez-le en plusieurs fichiers.']);
        }

        $columns = $this->columns($sheet);
        $rows = [];
        for ($number = 2; $number <= $sheet->getHighestDataRow(); $number++) {
            $row = [];
            foreach (array_keys(self::COLUMNS) as $name) {
                $row[$name] = isset($columns[$name]) ? $this->value($sheet, $columns[$name], $number) : null;
            }
            if (array_filter($row, fn ($value) => $value !== null) !== []) {
                $rows[$number] = $row;
            }
        }

        return $rows;
    }

    /** Lit une case. Une formule est refusée. */
    private function value(Worksheet $sheet, int $column, int $row): string|false|null
    {
        $cell = $sheet->getCell([$column, $row]);
        if ($cell->getDataType() === DataType::TYPE_FORMULA) {
            return false;
        }
        $value = $cell->getValue();
        // Excel transforme un long code-barres en nombre : on le remet en chiffres entiers.
        if (is_float($value) && floor($value) === $value && abs($value) < 1e15) {
            $value = number_format($value, 0, '', '');
        }
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /** Retrouve chaque colonne par son titre, quel que soit l'ordre. */
    private function columns(Worksheet $sheet): array
    {
        $titles = collect(self::COLUMNS)->mapWithKeys(fn ($title, $name) => [$this->plain($title) => $name]);
        $found = [];
        for ($i = 1; $i <= min(30, Coordinate::columnIndexFromString($sheet->getHighestDataColumn())); $i++) {
            $name = $titles->get($this->plain((string) $sheet->getCell([$i, 1])->getValue()));
            if ($name && ! isset($found[$name])) {
                $found[$name] = $i;
            }
        }
        $missing = array_diff(['code', 'name', 'product_type'], array_keys($found));
        if ($missing !== []) {
            throw ValidationException::withMessages(['file' => 'Colonnes manquantes : '.implode(', ', array_map(fn ($name) => self::COLUMNS[$name], $missing)).'. Partez du modèle.']);
        }

        return $found;
    }

    /** Un petit fichier piégé peut devenir énorme une fois ouvert : on regarde sa vraie taille avant. */
    private function mustBeReasonable(string $path): void
    {
        $zip = new ZipArchive;
        $size = 0;
        $opened = $zip->open($path) === true;
        for ($i = 0; $opened && $i < $zip->numFiles; $i++) {
            $size += $zip->statIndex($i)['size'] ?? 0;
        }
        if ($opened) {
            $zip->close();
        }
        if (! $opened || $size > self::MAX_OPENED_BYTES) {
            throw ValidationException::withMessages(['file' => 'Ce fichier Excel est illisible ou trop volumineux.']);
        }
    }

    /** Les choix possibles, retrouvés par leur nom ou leur code, sans tenir compte des accents. */
    private function choicesByName(Organization $organization): array
    {
        $lists = ['type' => []];
        foreach (ProductCatalogService::TYPES as $code => $label) {
            $lists['type'][$this->plain($code)] = $lists['type'][$this->plain($label)] = $code;
        }
        $choices = $this->catalog->choices($organization);
        foreach (ProductCatalogService::LINK_FIELDS as $list) {
            $lists[$list] = [];
            foreach ($choices[$list] ?? [] as $reference) {
                $lists[$list][$this->plain($reference->name)] = $lists[$list][$this->plain($reference->code)] = $reference->id;
            }
        }

        return $lists;
    }

    /** « Médicament » et « medicament » deviennent le même mot. */
    private function plain(string $text): string
    {
        return Str::of($text)->ascii()->lower()->squish()->toString();
    }
}
