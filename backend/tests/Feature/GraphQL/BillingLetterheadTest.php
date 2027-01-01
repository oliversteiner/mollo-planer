<?php

namespace Tests\Feature\GraphQL;

use App\Core\Pdf\LetterheadRejected;
use App\Core\Pdf\PageLayout;
use App\Core\Pdf\PdfFonts;
use App\Core\Pdf\PdfFrameSettings;
use App\Models\BillingSetting;
use App\Models\Document;
use App\Services\Billing\InvoicePdf;
use App\Services\Billing\InvoiceSheet;
use App\Services\DocumentPdf;
use Dompdf\Dompdf;
use Fpdf\Fpdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/**
 * Billing, part F (Auftrag 39): the letterhead of the PDF frame, its checks, where it lies, the layout and the option
 * for documents.
 */
class BillingLetterheadTest extends GraphQLTestCase
{
    private const UPLOAD = 'mutation ($file: Upload!) { uploadLetterhead(file: $file) { letterhead { fileName pages } } }';

    /** Fill colours only the letterhead uses (RGB 0–255), to find where its pages lie. */
    private const MARK_FIRST = [26, 51, 77];

    private const MARK_FOLLOWING = [204, 102, 51];

    private const MARK_THIRD = [10, 200, 10];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        BillingSetting::current()->fill([
            'name' => 'Mollo', 'street' => 'Weg', 'house_number' => '2', 'postal_code' => '3000', 'city' => 'Bern',
            'country' => 'CH', 'iban' => 'CH9300762011623852957',
        ])->save();
    }

    /**
     * A letterhead made with FPDF: each page a square in its own colour.
     *
     * @param  list<array{int, int, int}>  $marks  one per page
     */
    private function letterhead(array $marks = [self::MARK_FIRST], string $format = 'A4', string $name = 'briefpapier.pdf'): UploadedFile
    {
        $pdf = new Fpdf('P', 'mm', $format);

        foreach ($marks as $mark) {
            $pdf->AddPage();
            $pdf->SetFillColor(...$mark);
            $pdf->Rect(10, 10, 20, 20, 'F');
        }

        return UploadedFile::fake()->createWithContent($name, $pdf->Output('S'));
    }

    /** A PDF 1.5 whose cross-reference is a stream: the free FPDI cannot read it. */
    private function compressedXref(): UploadedFile
    {
        $objects = ['<< /Type /Catalog /Pages 2 0 R >>', '<< /Type /Pages /Kids [3 0 R] /Count 1 >>', '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595.28 841.89] >>'];
        $pdf = "%PDF-1.5\n";
        $offsets = [];

        foreach ($objects as $index => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($index + 1)." 0 obj\n{$object}\nendobj\n";
        }

        $xref = strlen($pdf);
        $rows = "\x00\x00\x00\xff";

        foreach ([...$offsets, $xref] as $offset) {
            $rows .= "\x01".pack('n', $offset)."\x00";
        }

        $pdf .= "4 0 obj\n<< /Type /XRef /Size 5 /Root 1 0 R /W [1 2 1] /Length ".strlen($rows)." >>\nstream\n{$rows}\nendstream\nendobj\nstartxref\n{$xref}\n%%EOF\n";

        return UploadedFile::fake()->createWithContent('neu.pdf', $pdf);
    }

    private function upload(UploadedFile $file, string $actor = 'admin', bool $confirmed = true): TestResponse
    {
        $this->as($actor);

        $this->withSession(['auth.password_confirmed_at' => $confirmed ? time() : 0]);

        return $this->multipartGraphQL(
            ['query' => self::UPLOAD, 'variables' => ['file' => null]],
            ['0' => ['variables.file']],
            ['0' => $file],
            ['Referer' => 'http://localhost'],
        );
    }

    /**
     * For each page of a PDF of the frame: the last fill colour of every template (imported page) it draws. A page of
     * the letterhead shows as its mark, the payment part as black; every letter page is a template of its own too (the
     * page laid out by dompdf), the watermark another one.
     *
     * @return list<list<string>>
     */
    private static function templatesPerPage(string $pdf): array
    {
        $stream = function (string $id) use ($pdf): string {
            // FPDF writes "stream\n<data>\nendstream". Take exactly that one newline: a lazy "\r?" before endstream also eats
            // a last data byte of 0x0d (about 1 in 256 compressed streams) and gzuncompress() fails with "data error".
            preg_match('/\n'.$id.' 0 obj\s*<<(.*?)>>\s*stream\n(.*?)\nendstream/s', $pdf, $object);

            return str_contains($object[1], 'FlateDecode') ? (string) gzuncompress($object[2]) : $object[2];
        };

        preg_match_all('#/(TPL\d+) (\d+) 0 R#', $pdf, $templates, PREG_SET_ORDER);
        $colourOf = [];

        foreach ($templates as [, $name, $id]) {
            preg_match_all('/([\d.]+ [\d.]+ [\d.]+) rg/', $stream($id), $colours);
            $colourOf[$name] = (string) end($colours[1]);
        }

        preg_match('#/Type\s*/Pages\s*/Kids\s*\[(.*?)\]#s', $pdf, $kids);
        preg_match_all('/(\d+) 0 R/', $kids[1], $pages);

        return array_map(function (string $page) use ($pdf, $stream, $colourOf): array {
            preg_match('/\n'.$page.' 0 obj\s*<<(.*?)>>\s*endobj/s', $pdf, $dictionary);
            preg_match('#/Contents (\d+) 0 R#', $dictionary[1], $contents);
            preg_match_all('#/(TPL\d+) Do#', $stream($contents[1]), $used);

            return array_map(fn (string $name): string => $colourOf[$name], $used[1]);
        }, $pages[1]);
    }

    /**
     * Only the marks of the letterhead on a page, in the order drawn.
     *
     * @param  list<string>  $page
     * @return list<string>
     */
    private static function marks(array $page): array
    {
        $marks = array_map(self::colour(...), [self::MARK_FIRST, self::MARK_FOLLOWING, self::MARK_THIRD]);

        return array_values(array_filter($page, fn (string $colour): bool => in_array($colour, $marks, true)));
    }

    /** A mark as FPDF writes the fill colour. */
    private static function colour(array $mark): string
    {
        return implode(' ', array_map(fn (int $value): string => sprintf('%.3F', $value / 255), $mark));
    }

    public function test_a_valid_letterhead_is_kept_on_the_private_disk(): void
    {
        $this->upload($this->letterhead([self::MARK_FIRST, self::MARK_FOLLOWING]))
            ->assertJsonMissingPath('errors')
            ->assertJsonPath('data.uploadLetterhead.letterhead', ['fileName' => 'briefpapier.pdf', 'pages' => 2]);

        $settings = PdfFrameSettings::load();
        $this->assertSame(2, $settings->letterhead->pages);
        Storage::disk('local')->assertExists($settings->letterhead->path);
        $this->assertStringStartsWith('pdf-frame/', $settings->letterhead->path);

        $this->as('member')->gql('{ letterheadAvailable }')->assertJsonPath('data.letterheadAvailable', true);
    }

    public function test_a_new_letterhead_replaces_the_old_file(): void
    {
        $this->upload($this->letterhead());
        $old = PdfFrameSettings::load()->letterhead->path;

        $this->upload($this->letterhead(name: 'neu.pdf'))->assertJsonPath('data.uploadLetterhead.letterhead.fileName', 'neu.pdf');

        Storage::disk('local')->assertMissing($old);
        $this->assertCount(1, Storage::disk('local')->allFiles('pdf-frame'));
    }

    public function test_unusable_files_are_refused_with_a_code_and_nothing_is_stored(): void
    {
        $cases = [
            LetterheadRejected::NOT_PDF => UploadedFile::fake()->createWithContent('bild.pdf', 'GIF89a'),
            LetterheadRejected::NOT_A4 => $this->letterhead(format: 'A5'),
            LetterheadRejected::PAGES => $this->letterhead([self::MARK_FIRST, self::MARK_FOLLOWING, self::MARK_THIRD]),
            LetterheadRejected::NOT_READABLE => $this->compressedXref(),
            LetterheadRejected::TOO_LARGE => UploadedFile::fake()->createWithContent('gross.pdf', '%PDF-1.4'.str_repeat(' ', 5 * 1024 * 1024)),
        ];

        foreach ($cases as $code => $file) {
            $this->upload($file)->assertJsonPath('errors.0.extensions.code', $code);
        }

        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertNull(PdfFrameSettings::load()->letterhead);
        $this->assertStringContainsString('PDF 1.4', __('pdf.letterhead.'.LetterheadRejected::NOT_READABLE));
    }

    public function test_without_billing_or_a_fresh_password_there_is_no_upload(): void
    {
        $this->upload($this->letterhead(), 'owner')->assertJsonPath('errors.0.message', __('graphql.unauthorized'));
        $this->upload($this->letterhead(), 'admin', confirmed: false)
            ->assertJsonPath('errors.0.extensions.validation.password.0', __('graphql.password_confirmation_required'));

        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_the_letterhead_lies_under_page_1_and_the_following_pages_but_never_under_the_payment_part(): void
    {
        $this->upload($this->letterhead([self::MARK_FIRST, self::MARK_FOLLOWING]));

        $pages = self::templatesPerPage(app(InvoicePdf::class)->renderSheet(InvoiceSheet::sample('de', 30, 3)));
        $payment = array_pop($pages);

        $this->assertGreaterThanOrEqual(2, count($pages), 'The sample with 30 items has more than one letter page.');
        $this->assertSame([self::colour(self::MARK_FIRST)], self::marks($pages[0]));
        $this->assertCount(2, $pages[0], 'Letterhead under, the letter page on top.');

        foreach (array_slice($pages, 1) as $page) {
            $this->assertSame([self::colour(self::MARK_FOLLOWING)], self::marks($page));
        }

        $this->assertNotContains(self::colour(self::MARK_FIRST), $payment);
        $this->assertNotContains(self::colour(self::MARK_FOLLOWING), $payment);
        $this->assertCount(1, $payment, 'The payment part is the one page of the QR bill, nothing under it.');
    }

    public function test_a_letterhead_of_one_page_lies_only_under_page_1(): void
    {
        $this->upload($this->letterhead([self::MARK_FIRST]));

        $pages = self::templatesPerPage(app(InvoicePdf::class)->renderSheet(InvoiceSheet::sample('de', 30, 3)));

        $this->assertSame([self::colour(self::MARK_FIRST)], self::marks($pages[0]));
        $this->assertSame([], self::marks($pages[1]), 'Following pages stay plain.');
        $this->assertCount(1, $pages[1], 'Only the letter page itself.');
    }

    public function test_a_draft_carries_the_watermark_on_every_page_also_on_the_payment_part(): void
    {
        $this->upload($this->letterhead([self::MARK_FIRST, self::MARK_FOLLOWING]));
        $issued = InvoiceSheet::sample('de', 30, 3);
        $draft = new InvoiceSheet(...array_merge(get_object_vars($issued), ['draft' => true]));

        $plain = self::templatesPerPage(app(InvoicePdf::class)->renderSheet($issued));
        $marked = self::templatesPerPage(app(InvoicePdf::class)->renderSheet($draft));

        $this->assertSame(count($plain), count($marked));

        foreach ($marked as $index => $page) {
            $this->assertCount(count($plain[$index]) + 1, $page, 'Page '.($index + 1).' has the watermark on top.');
        }

        $this->assertCount(2, end($marked), 'A draft must not be paid: the watermark lies over the payment part too (decision Oliver 27.11.).');
    }

    public function test_documents_take_the_letterhead_only_when_asked(): void
    {
        $this->upload($this->letterhead([self::MARK_FIRST]));
        $document = Document::factory()->for($this->project)->create(['content' => "# Titel\n\nText"]);

        $without = self::templatesPerPage(app(DocumentPdf::class)->render($document->fresh()));
        $with = self::templatesPerPage(app(DocumentPdf::class)->render($document->fresh(), withLetterhead: true));

        $this->assertSame([[]], array_map(self::marks(...), $without));
        $this->assertSame([[self::colour(self::MARK_FIRST)]], array_map(self::marks(...), $with));

        // Through the API, as a member without billing.manage.
        $this->as('member')->gql('mutation ($id: ID!) { exportDocumentPdf(id: $id, withLetterhead: true) { mimeType } }', ['id' => $document->id])
            ->assertJsonMissingPath('errors');
    }

    public function test_a_font_of_the_time_with_mpdf_falls_back_to_dejavu_sans(): void
    {
        foreach (['freesans', 'freeserif', 'dejavusanscondensed'] as $old) {
            (new PdfFrameSettings(font: 'dejavuserif'))->save();
            DB::table('app_settings')->where('key', PdfFrameSettings::KEY)
                ->update(['value' => json_encode(['font' => $old])]);

            $this->assertSame('dejavusans', PdfFrameSettings::load()->font, $old.' is no longer offered (Auftrag 81 B).');
        }

        $this->assertSame(['dejavusans', 'dejavuserif', 'dejavusansmono'], array_keys(PdfFonts::ALL));
    }

    public function test_the_layout_is_kept_and_checked(): void
    {
        $layout = ['topFirst' => 105, 'topFollowing' => 40, 'bottom' => 30, 'left' => 22, 'right' => 18, 'addressLeft' => 115, 'addressTop' => 50, 'addressWidth' => 75, 'addressHeight' => 30];
        $mutation = 'mutation ($input: PdfFrameInput!) { updatePdfFrame(input: $input) { layout { topFirst addressLeft } font addressWindow } }';

        $this->as('admin')->withSession(['auth.password_confirmed_at' => time()])
            ->gql($mutation, ['input' => ['layout' => $layout, 'font' => 'dejavuserif', 'addressWindow' => 'right']])
            ->assertJsonMissingPath('errors')
            ->assertJsonPath('data.updatePdfFrame', ['layout' => ['topFirst' => 105, 'addressLeft' => 115], 'font' => 'dejavuserif', 'addressWindow' => 'right']);
        $this->assertSame(105.0, PdfFrameSettings::load()->layout->topFirst);

        $this->as('admin')->withSession(['auth.password_confirmed_at' => time()])
            ->gql($mutation, ['input' => ['layout' => ['addressLeft' => 150] + $layout, 'font' => 'dejavuserif', 'addressWindow' => 'right']])
            ->assertJsonPath('errors.0.extensions.validation', fn (array $errors) => in_array(__('pdf.address_outside'), array_merge(...array_values($errors)), true));
        $this->as('admin')->withSession(['auth.password_confirmed_at' => time()])
            ->gql($mutation, ['input' => ['layout' => $layout, 'font' => 'comic', 'addressWindow' => 'left']])
            ->assertJsonPath('errors.0.extensions.validation', fn (array $errors) => count($errors) === 1);
        $this->as('admin')->withSession(['auth.password_confirmed_at' => 0])->gql($mutation, ['input' => ['layout' => $layout, 'font' => 'dejavusans', 'addressWindow' => 'left']])
            ->assertJsonPath('errors.0.extensions.validation.password.0', __('graphql.password_confirmation_required'));
    }

    /**
     * The page numbers of a PDF of the frame with their place: per page [text, left, right, baseline], in mm from the left
     * and from the top. dompdf writes each text as "x y Td /F1 8.0 Tf [(UTF-16)] TJ".
     *
     * @return list<array{string, float, float, float}|null>
     */
    private static function pageNumbers(string $pdf): array
    {
        $metrics = (new Dompdf)->getFontMetrics();
        $font = (string) $metrics->getFont('DejaVu Sans');
        preg_match_all('/\n\d+ 0 obj\s*<<((?:(?!endobj).)*?)>>\s*stream\n(.*?)\nendstream/s', $pdf, $objects, PREG_SET_ORDER);
        $pages = [];

        foreach ($objects as [, $dictionary, $data]) {
            if (! str_contains($dictionary, '/Subtype /Form')) {
                continue;
            }

            $content = str_contains($dictionary, 'FlateDecode') ? (string) gzuncompress($data) : $data;
            preg_match_all('/BT ([\d.]+) ([\d.]+) Td \/F\d+ 8\.0+ Tf\s+\[\((.*?)\)\] TJ ET/s', $content, $texts, PREG_SET_ORDER);
            $found = null;

            foreach ($texts as [, $x, $y, $raw]) {
                $text = mb_convert_encoding(stripslashes($raw), 'UTF-8', 'UTF-16BE');

                if (preg_match('/^(Seite|Page) \d+ (von|of) \d+$/', $text) === 1) {
                    self::assertNull($found, 'A page has one page number, not two.');
                    $left = (float) $x * 25.4 / 72;
                    $found = [$text, $left, $left + $metrics->getTextWidth($text, $font, 8) * 25.4 / 72, 297 - (float) $y * 25.4 / 72];
                }
            }

            $pages[] = $found;
        }

        return $pages;
    }

    public function test_the_page_number_lies_in_its_area_and_ends_at_the_right_margin(): void
    {
        $area = PageLayout::PAGE_NUMBER;

        foreach ([20, 32.5] as $margin) {
            (new PdfFrameSettings(layout: PageLayout::fromArray(['right' => $margin])))->save();
            $numbers = self::pageNumbers(app(InvoicePdf::class)->renderSheet(InvoiceSheet::sample('de', 60, 3)));

            $this->assertNull(array_pop($numbers), 'The payment part has none and does not count.');
            $total = count($numbers);
            $this->assertGreaterThanOrEqual(3, $total);

            foreach ($numbers as $index => $number) {
                $this->assertNotNull($number);
                [$text, $left, $right, $baseline] = $number;
                $this->assertSame('Seite '.($index + 1).' von '.$total, $text);
                $this->assertEqualsWithDelta(210 - $margin, $right, 0.05, 'Flush right.');
                $this->assertGreaterThanOrEqual(210 - $margin - $area['pageNumberWidth'], $left);
                // 8 pt high capitals are 2.06 mm: half of them below the middle of the area.
                $this->assertEqualsWithDelta(297 - $area['pageNumberBottom'] - $area['pageNumberHeight'] / 2 + 1.03, $baseline, 0.2);
            }
        }
    }

    public function test_the_area_is_wide_enough_in_every_font(): void
    {
        $metrics = (new Dompdf)->getFontMetrics();

        foreach (PdfFonts::ALL as $name) {
            $this->assertLessThan(PageLayout::PAGE_NUMBER['pageNumberWidth'], $metrics->getTextWidth('Seite 99 von 99', (string) $metrics->getFont($name), 8) * 25.4 / 72, $name);
        }
    }

    public function test_one_letter_page_or_the_setting_off_means_no_page_number(): void
    {
        $this->upload($this->letterhead());
        $document = Document::factory()->for($this->project)->create(['content' => str_repeat("Ein Absatz.\n\n", 150)]);
        $short = Document::factory()->for($this->project)->create(['content' => 'Text']);
        $invoice = fn (int $items): array => array_filter(self::pageNumbers(app(InvoicePdf::class)->renderSheet(InvoiceSheet::sample('de', $items, 1))));
        $pdf = fn (Document $of): array => array_filter(self::pageNumbers(app(DocumentPdf::class)->render($of->fresh(), withLetterhead: true)));

        $this->assertSame([], $invoice(2), 'No «Seite 1 von 1».');
        $this->assertSame([], $pdf($short));
        $this->assertNotSame([], $invoice(60));
        $this->assertGreaterThanOrEqual(2, count($pdf($document)));
        $this->assertEqualsWithDelta(190, array_values($pdf($document))[0][2], 0.05, 'In a document flush right too.');

        PdfFrameSettings::load()->with(printPageNumber: false)->save();
        $this->assertSame([], $invoice(60));
        $this->assertSame([], $pdf($document));
        $this->upload($this->letterhead(name: 'neu.pdf'));
        $this->assertFalse(PdfFrameSettings::load()->printPageNumber, 'A new letterhead keeps the setting.');
        $this->assertCount(1, array_filter(self::pageNumbers(app(DocumentPdf::class)->render($short->fresh()))), 'Without letterhead the own footer stays as it is.');
    }

    public function test_the_page_number_is_on_until_it_is_turned_off_and_stays_when_a_client_does_not_send_it(): void
    {
        DB::table('app_settings')->insert(['key' => PdfFrameSettings::KEY, 'value' => json_encode(['font' => 'dejavuserif']), 'created_at' => now(), 'updated_at' => now()]);
        $this->assertTrue(PdfFrameSettings::load()->printPageNumber, 'Installations from before have it on.');

        $input = ['layout' => PageLayout::DEFAULTS, 'font' => 'dejavusans', 'addressWindow' => 'left'];
        $save = fn (array $more) => $this->as('admin')->withSession(['auth.password_confirmed_at' => time()])
            ->gql('mutation ($input: PdfFrameInput!) { updatePdfFrame(input: $input) { printPageNumber } }', ['input' => $input + $more])
            ->assertJsonMissingPath('errors');

        $save(['printPageNumber' => false])->assertJsonPath('data.updatePdfFrame.printPageNumber', false);
        $save([])->assertJsonPath('data.updatePdfFrame.printPageNumber', false);
        $this->as('admin')->gql('{ pdfFrame { printPageNumber } }')->assertJsonPath('data.pdfFrame.printPageNumber', false);
        $save(['printPageNumber' => true])->assertJsonPath('data.updatePdfFrame.printPageNumber', true);
    }

    public function test_with_a_page_number_the_text_ends_above_it(): void
    {
        $save = fn (float $bottom, array $more = []) => $this->as('admin')->withSession(['auth.password_confirmed_at' => time()])
            ->gql('mutation ($input: PdfFrameInput!) { updatePdfFrame(input: $input) { layout { bottom } } }', ['input' => [
                'layout' => ['bottom' => $bottom] + PageLayout::DEFAULTS, 'font' => 'dejavusans', 'addressWindow' => 'left', ...$more,
            ]]);

        $this->assertSame(14.0, PageLayout::minBottom(true), 'The height of the area and its distance from the edge.');
        $this->as('admin')->gql('{ pdfFrame { minBottomWithPageNumber } }')->assertJsonPath('data.pdfFrame.minBottomWithPageNumber', 14);

        $this->assertSame(['input.layout.bottom' => [__('pdf.bottom_page_number', ['min' => 14])]], $save(13.5, ['printPageNumber' => true])->json('errors.0.extensions.validation'));
        $save(13.5)->assertJsonPath('data.updatePdfFrame', null);
        $save(14)->assertJsonPath('data.updatePdfFrame.layout.bottom', 14);

        $save(5, ['printPageNumber' => false])->assertJsonPath('data.updatePdfFrame.layout.bottom', 5);
        $save(6)->assertJsonPath('data.updatePdfFrame.layout.bottom', 6);
        $save(4.5)->assertJsonPath('data.updatePdfFrame', null);
        $save(6, ['printPageNumber' => true])->assertJsonPath('data.updatePdfFrame', null);
        $this->assertFalse(PdfFrameSettings::load()->printPageNumber, 'Turning it on needs the margin too.');
    }

    public function test_a_smaller_margin_saved_before_stays_until_someone_changes_it(): void
    {
        PdfFrameSettings::load()->with(layout: PageLayout::fromArray(['bottom' => 8]))->save();

        $this->as('admin')->gql('{ pdfFrame { printPageNumber layout { bottom } } }')
            ->assertJsonPath('data.pdfFrame', ['printPageNumber' => true, 'layout' => ['bottom' => 8]]);
        $this->assertNotSame([], array_filter(self::pageNumbers(app(InvoicePdf::class)->renderSheet(InvoiceSheet::sample('de', 60, 1)))), 'Invoices are still made.');
        $this->assertSame(8.0, PdfFrameSettings::load()->layout->bottom);
    }

    public function test_the_sample_invoice_and_the_defaults(): void
    {
        $file = $this->as('admin')->gql('mutation { sampleInvoicePdf(locale: EN) { fileName contentBase64 } }')
            ->assertJsonMissingPath('errors')->json('data.sampleInvoicePdf');

        $this->assertSame('sample-invoice.pdf', $file['fileName']);
        $this->assertStringStartsWith('%PDF-', base64_decode($file['contentBase64']));

        $this->as('admin')->gql('{ pdfFrame { letterhead { pages } defaults { topFirst topFollowing bottom left right addressLeft addressTop addressWidth addressHeight } font fonts { key } addressWindow } }')
            ->assertJsonPath('data.pdfFrame.letterhead', null)
            ->assertJsonPath('data.pdfFrame.defaults', ['topFirst' => 100, 'topFollowing' => 35, 'bottom' => 25, 'left' => 20, 'right' => 20, 'addressLeft' => 20, 'addressTop' => 50, 'addressWidth' => 75, 'addressHeight' => 30])
            ->assertJsonPath('data.pdfFrame.font', 'dejavusans')
            ->assertJsonPath('data.pdfFrame.addressWindow', 'left');

        $this->as('owner')->gql('{ pdfFrame { font } }')->assertJsonPath('errors.0.message', __('graphql.unauthorized'));
        $this->as('member')->gql('{ letterheadAvailable }')->assertJsonPath('data.letterheadAvailable', false);
    }
}
