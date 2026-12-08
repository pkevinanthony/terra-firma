<?php
defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/search.php';

class TF_El_Docs_Search extends TF_El_Search {

	const ID = 'docs-search';

	protected $styles  = array( 'tf-el-search' );
	protected $scripts = array( 'tf-el-search' );

	public function get_style_depends() {
		return $this->styles;
	}

	public function get_icon() {
		return 'eicon-site-search';
	}

	public function get_keywords() {
		return array( 'docs', 'betterdocs', 'knowledge base', 'search', 'help' );
	}

	protected function register_controls() {
		parent::register_controls();
		$this->remove_control( 'types' );
		$this->update_control( 'placeholder', array( 'default' => __( 'Search the docs…', 'terra-firma' ) ) );
		$this->update_control( 'label', array( 'default' => __( 'Search the docs', 'terra-firma' ) ) );
	}

	protected function s() {
		$s          = parent::s();
		$s['types'] = array( 'docs' );
		return $s;
	}
}
