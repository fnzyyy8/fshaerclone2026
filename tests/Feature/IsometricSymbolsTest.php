<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use Tests\TestCase;

/**
 * The SK / SR isometric editor draws its components with the symbol library in
 * public/js/isometric-symbols.js. Every fitting / equipment material of the
 * isometric specs must have a symbol there, and the editor must load it.
 */
class IsometricSymbolsTest extends TestCase
{
    private function symbolFields(): array
    {
        $js = file_get_contents(public_path('js/isometric-symbols.js'));
        $this->assertNotFalse($js);
        $this->assertSame(1, preg_match('/const FIELD_SYMBOL = \{(.*?)\};/s', $js, $block));
        preg_match_all('/^\s*(qty_[a-z0-9_]+):\s*\'([a-z_]+)\'/m', $block[1], $m);

        return array_combine($m[1], $m[2]);
    }

    public function test_every_isometric_fitting_material_has_a_symbol(): void
    {
        $fields = $this->symbolFields();
        $js = file_get_contents(public_path('js/isometric-symbols.js'));

        $materials = array_keys(AppSetting::defaultIsometricAsmeSpecs()['materials']);
        $fittings = array_filter($materials, fn ($f) => str_starts_with($f, 'qty_'));

        $this->assertNotEmpty($fittings);
        foreach ($fittings as $field) {
            $this->assertArrayHasKey($field, $fields, "No isometric symbol for {$field}");
            $this->assertMatchesRegularExpression(
                '/^\s*'.$fields[$field].':\s*\{\s*kind:/m',
                $js,
                "Symbol {$fields[$field]} for {$field} is not in the catalog"
            );
        }
    }

    public function test_editor_palette_fields_have_symbols_and_the_editor_loads_the_library(): void
    {
        $fields = $this->symbolFields();
        $component = file_get_contents(resource_path('js/domains/modules/components/IsometricEditor.vue'));
        $editor = file_get_contents(resource_path('js/domains/modules/composables/useIsometricEditor.ts'));

        $this->assertStringContainsString("'/js/isometric-symbols.js'", $component);

        preg_match_all("/\{ field: '(qty_[a-z0-9_]+)', btn:/", $editor, $m);
        $this->assertNotEmpty($m[1]);
        foreach ($m[1] as $field) {
            $this->assertArrayHasKey($field, $fields, "Palette item {$field} has no isometric symbol");
        }
    }
}
