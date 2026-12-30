<?php
namespace Opencart\System\Library\Extension\OcnThemeAiSimple;

// Only portable presentation fields. Never serialize the entire settings form.
final class DesignSettings {
	public const FORMAT = 1;
	public const LIMIT = 20;

	public function __construct(private array $colors, private array $accents) {}

	// These overrides use the same fields as the store's own design library.
	public static function storefrontDesigns(): array {
		return [
			'electronics' => [
				'style' => 'compact',
				'header_layout' => 'wide',
				'footer_layout' => 'dark',
				'style_values[width]' => 'wide',
				'style_values[density]' => 'compact',
				'style_values[radius]' => 'normal',
				'style_values[shadow]' => 'none',
				'style_values[typeface]' => 'golos',
				'style_values[font_source]' => 'local',
				'palette_default' => 'custom',
				'palette[accent]' => '#164bb8',
				'palette[light_bg]' => '#f3f6fb',
				'palette[light_text]' => '#17243b',
				'catalog_columns[lg]' => '4',
				'catalog_columns[xl]' => '4',
				'catalog_columns[xxl]' => '4',
				'card[description]' => '1',
				'product[layout]' => 'tabs'
			],
			'interior' => [
				'style' => 'showcase',
				'header_layout' => 'compact',
				'footer_layout' => 'compact',
				'style_values[width]' => 'normal',
				'style_values[density]' => 'airy',
				'style_values[radius]' => 'round',
				'style_values[shadow]' => 'light',
				'style_values[typeface]' => 'lora',
				'style_values[font_source]' => 'local',
				'palette_default' => 'custom',
				'palette[accent]' => '#784532',
				'palette[light_bg]' => '#fbf4ea',
				'palette[light_text]' => '#35271f',
				'catalog_columns[lg]' => '3',
				'catalog_columns[xl]' => '3',
				'catalog_columns[xxl]' => '3',
				'card[description]' => '0',
				'product[layout]' => 'sections'
			]
		];
	}

	public function rules(): array {
		$rules = [
			'style' => array_keys(StyleSettings::PRESETS),
			'header_layout' => ['classic', 'wide', 'compact'],
			'footer_layout' => ['classic', 'dark', 'compact'],
			'palette_default' => array_keys($this->accents),
			'style_values[max_width]' => ['min' => 1024, 'max' => 2560],
			'product[layout]' => ['tabs', 'sections', 'sidebar'],
			'product[badge_order]' => StyleSettings::BADGE_ORDERS
		];
		foreach (StyleSettings::VALUES as $key => $choices) $rules["style_values[$key]"] = $choices;
		foreach ($this->colors as $key => $_) $rules["palette[$key]"] = 'color';
		foreach (StyleSettings::CATALOG_COLUMNS as $key => $max) $rules["catalog_columns[$key]"] = ['min' => 0, 'max' => $max];
		foreach (StyleSettings::CARD_PARTS as $key) $rules["card[$key]"] = ['0', '1'];
		foreach (['labels', 'home', 'wishlist', 'compare'] as $key) $rules["mobile[$key]"] = ['0', '1'];
		foreach (StyleSettings::MOBILE_ITEMS as $key) {
			if ($key === 'filters') continue;
			$rules["mobile[order][$key]"] = ['min' => 0, 'max' => 999];
		}
		foreach (['sticky', 'sticky_desktop', 'nav_sticky', 'progress', 'sale', 'new', 'rated'] as $key) $rules["product[$key]"] = ['0', '1'];
		$rules['product[progress_color]'] = 'color';
		$rules['product[days]'] = ['min' => 1, 'max' => 365];
		return $rules;
	}

	public function valid(mixed $values): bool {
		$rules = $this->rules();
		if (!is_array($values) || count($values) !== count($rules)) return false;
		foreach ($rules as $key => $rule) {
			$value = $values[$key] ?? null;
			if (!is_string($value)) return false;
			if ($rule === 'color') {
				if (!preg_match('/^#[0-9a-f]{6}$/D', $value)) return false;
			} elseif (isset($rule['min'])) {
				if (!preg_match('/^(0|[1-9][0-9]{0,3})$/D', $value) || (int)$value < $rule['min'] || (int)$value > $rule['max']) return false;
			} elseif (!in_array($value, $rule, true)) return false;
		}
		return true;
	}

	public function capture(array $settings): array {
		$style = StyleSettings::read($settings);
		$accent = $settings['theme_ai_simple_palette_default'] ?? '';
		$data = [
			'style' => $style['ocn_style'],
			'style_values' => $style['ocn_style_values'],
			'header_layout' => StyleSettings::headerLayout($settings['theme_ai_simple_header_layout'] ?? null),
			'footer_layout' => StyleSettings::footerLayout($settings['theme_ai_simple_footer_layout'] ?? null),
			'palette_default' => is_string($accent) && isset($this->accents[$accent]) ? $accent : 'custom',
			'catalog_columns' => StyleSettings::catalogColumns($settings['theme_ai_simple_catalog_columns'] ?? null),
			'card' => StyleSettings::cardParts($settings['theme_ai_simple_card'] ?? null),
			'mobile' => StyleSettings::mobileNav($settings['theme_ai_simple_mobile'] ?? null),
			'product' => StyleSettings::product($settings['theme_ai_simple_product'] ?? null)
		];
		foreach ($this->colors as $key => $default) {
			$value = $settings['theme_ai_simple_palette'][$key] ?? null;
			$data['palette'][$key] = is_string($value) && preg_match('/^#[0-9a-f]{6}$/iD', $value) ? strtolower($value) : $default;
		}
		$result = [];
		foreach ($this->rules() as $key => $_) {
			$value = $data;
			foreach (explode('[', str_replace(']', '', $key)) as $part) $value = $value[$part];
			$result[$key] = (string)(is_bool($value) ? (int)$value : $value);
		}
		return $result;
	}
}
