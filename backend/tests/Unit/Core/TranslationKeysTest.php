<?php

namespace Tests\Unit\Core;

use App\Core\Translation\KeyRules;
use App\Core\Translation\TranslationFiles;
use PHPUnit\Framework\TestCase;

/**
 * The files and the rules for keys behind locale:check. That the languages of the repository keep the rules is checked by
 * tests/Feature/Core/LocaleCheckTest.php, which calls the command.
 */
class TranslationKeysTest extends TestCase
{
    public function test_all_files_of_the_interface_are_read(): void
    {
        $files = array_keys($this->texts('en'));

        $this->assertContains('backend/lang/*/validation.php', $files);
        $this->assertContains('frontend/i18n/locales/*.json', $files);
        $this->assertContains('frontend/layers/addressbook/i18n/locales/*.json', $files);
        $this->assertSame([TranslationFiles::SENTENCES], array_values(array_diff(array_keys($this->texts('de')), $files)));
    }

    public function test_a_missing_key_and_a_missing_file_are_found(): void
    {
        $source = ['a.json' => ['one' => 'One', 'two' => 'Two'], 'b.json' => ['three' => 'Three']];

        $this->assertSame(['a.json: two', 'b.json: three'], KeyRules::missing($source, ['a.json' => ['one' => 'Eins']]));
    }

    public function test_a_foreign_word_in_a_key_is_found(): void
    {
        $source = ['a.json' => ['kinds.behoben' => 'Fixed', 'isGelöscht' => 'Deleted', 'role.MITGLIED' => 'Member', 'kinds.fixed' => 'Fixed']];
        $german = ['a.json' => ['kinds.behoben' => 'Behoben', 'isGelöscht' => 'Gelöscht', 'role.MITGLIED' => 'Mitglied', 'kinds.fixed' => 'Behoben']];

        $this->assertSame(['a.json: kinds.behoben (behoben)', 'a.json: isGelöscht (gelöscht)'], KeyRules::foreign($source, [$german]));
    }

    /**
     * @return array<string, array<string, string>>
     */
    private function texts(string $locale): array
    {
        return new TranslationFiles(dirname(__DIR__, 4))->texts($locale);
    }
}
