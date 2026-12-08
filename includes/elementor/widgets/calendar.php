<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager as CM;
use Elementor\Repeater;

class TF_El_Calendar extends TF_El_Widget {

	const ID = 'calendar';

	protected $scripts = array( 'tf-el-calendar' );

	public function get_icon() {
		return 'eicon-calendar';
	}

	public function get_keywords() {
		return array( 'calendar', 'events', 'schedule', 'month', 'agenda', 'dates' );
	}

	protected function register_controls() {
		$sources = array( 'manual' => __( 'Events I add here', 'terra-firma' ) );
		if ( function_exists( 'tribe_get_events' ) ) {
			$sources['tribe'] = __( 'The Events Calendar', 'terra-firma' );
			$sources['both']  = __( 'Both', 'terra-firma' );
		}
		$this->section( 'c_events', __( 'Events', 'terra-firma' ) );
		$this->select( 'source', __( 'Events from', 'terra-firma' ), $sources, 'manual' );
		$r = new Repeater();
		$r->add_control( 'title', array( 'label' => __( 'Title', 'terra-firma' ), 'type' => CM::TEXT, 'default' => __( 'Event', 'terra-firma' ) ) );
		$r->add_control( 'start', array( 'label' => __( 'Starts', 'terra-firma' ), 'type' => CM::DATE_TIME, 'default' => gmdate( 'Y-m-d 10:00', time() + 3 * DAY_IN_SECONDS ) ) );
		$r->add_control( 'end', array( 'label' => __( 'Ends (optional)', 'terra-firma' ), 'type' => CM::DATE_TIME ) );
		$r->add_control( 'all_day', array( 'label' => __( 'All day', 'terra-firma' ), 'type' => CM::SWITCHER ) );
		$r->add_control( 'place', array( 'label' => __( 'Place', 'terra-firma' ), 'type' => CM::TEXT ) );
		$r->add_control( 'text', array( 'label' => __( 'Description', 'terra-firma' ), 'type' => CM::TEXTAREA, 'rows' => 3 ) );
		$r->add_control( 'link', array( 'label' => __( 'Link', 'terra-firma' ), 'type' => CM::URL ) );
		$r->add_control( 'color', array( 'label' => __( 'Color', 'terra-firma' ), 'type' => CM::COLOR ) );
		$this->add_control(
			'events',
			array(
				'type'        => CM::REPEATER,
				'fields'      => $r->get_controls(),
				'title_field' => '{{{ title }}}',
				'condition'   => array( 'source!' => 'tribe' ),
				'default'     => array(
					array( 'title' => __( 'Open house', 'terra-firma' ), 'start' => gmdate( 'Y-m-d 10:00', time() + 3 * DAY_IN_SECONDS ), 'place' => __( 'Main office', 'terra-firma' ) ),
					array( 'title' => __( 'Workshop', 'terra-firma' ), 'start' => gmdate( 'Y-m-d 14:00', time() + 9 * DAY_IN_SECONDS ), 'end' => gmdate( 'Y-m-d 16:00', time() + 9 * DAY_IN_SECONDS ) ),
					array( 'title' => __( 'Team retreat', 'terra-firma' ), 'start' => gmdate( 'Y-m-d 00:00', time() + 16 * DAY_IN_SECONDS ), 'end' => gmdate( 'Y-m-d 00:00', time() + 18 * DAY_IN_SECONDS ), 'all_day' => 'yes' ),
				),
			)
		);
		$this->number( 'tribe_count', __( 'Events to load from The Events Calendar', 'terra-firma' ), 100, array( 'min' => 1, 'max' => 500, 'condition' => array( 'source!' => 'manual' ) ) );
		$this->end();
		$this->section( 'c_view', __( 'View', 'terra-firma' ) );
		$this->select( 'view', __( 'Start with', 'terra-firma' ), array( 'month' => __( 'Month grid', 'terra-firma' ), 'list' => __( 'List of upcoming events', 'terra-firma' ) ), 'month' );
		$this->toggle( 'switch', __( 'Let visitors switch between month and list', 'terra-firma' ) );
		$this->toggle( 'past', __( 'Show past events in the list', 'terra-firma' ), '' );
		$this->number( 'list_count', __( 'Events in the list', 'terra-firma' ), 10, array( 'min' => 1, 'max' => 100 ) );
		$this->end();
		$this->section( 's_cal', __( 'Calendar', 'terra-firma' ), 'style' );
		$this->color( 'accent', __( 'Accent color', 'terra-firma' ), '{{WRAPPER}} .tf-cal', '--tf-cal-accent' );
		$this->color( 'event', __( 'Default event color', 'terra-firma' ), '{{WRAPPER}} .tf-cal', '--tf-cal-event' );
		$this->color( 'today', __( 'Today highlight', 'terra-firma' ), '{{WRAPPER}} .tf-cal', '--tf-cal-today' );
		$this->color( 'line', __( 'Grid lines', 'terra-firma' ), '{{WRAPPER}} .tf-cal', '--tf-cal-line' );
		$this->typo( 'head_typo', '{{WRAPPER}} .tf-cal-title', __( 'Month title', 'terra-firma' ) );
		$this->end();
	}

	/** Every event as [title, start ISO, end ISO, all day, url, place, text, color]. */
	private function events( $s ) {
		$out = array();
		$tz  = wp_timezone();
		if ( 'tribe' !== $s['source'] ) {
			foreach ( (array) $s['events'] as $e ) {
				if ( empty( $e['start'] ) ) {
					continue;
				}
				try {
					$st = new DateTime( $e['start'], $tz );
					$en = ! empty( $e['end'] ) ? new DateTime( $e['end'], $tz ) : null;
				} catch ( Exception $x ) {
					continue;
				}
				$out[] = array(
					't'   => (string) $e['title'],
					's'   => $st->format( 'c' ),
					'e'   => $en && $en > $st ? $en->format( 'c' ) : '',
					'a'   => self::on( $e, 'all_day' ),
					'u'   => esc_url( $e['link']['url'] ?? '' ),
					'x'   => ! empty( $e['link']['is_external'] ),
					'p'   => (string) ( $e['place'] ?? '' ),
					'd'   => (string) ( $e['text'] ?? '' ),
					'c'   => sanitize_hex_color( $e['color'] ?? '' ),
				);
			}
		}
		if ( 'manual' !== $s['source'] && function_exists( 'tribe_get_events' ) ) {
			$posts = tribe_get_events(
				array(
					'posts_per_page' => max( 1, min( 500, (int) $s['tribe_count'] ) ),
					'start_date'     => gmdate( 'Y-m-d', time() - 62 * DAY_IN_SECONDS ),
					'eventDisplay'   => 'custom',
				)
			);
			foreach ( (array) $posts as $p ) {
				$st    = function_exists( 'tribe_get_start_date' ) ? tribe_get_start_date( $p, false, 'c' ) : '';
				$en    = function_exists( 'tribe_get_end_date' ) ? tribe_get_end_date( $p, false, 'c' ) : '';
				$out[] = array(
					't' => get_the_title( $p ),
					's' => (string) $st,
					'e' => (string) $en,
					'a' => function_exists( 'tribe_event_is_all_day' ) && tribe_event_is_all_day( $p ),
					'u' => get_permalink( $p ),
					'x' => false,
					'p' => function_exists( 'tribe_get_venue' ) ? (string) tribe_get_venue( $p->ID ) : '',
					'd' => wp_trim_words( wp_strip_all_tags( get_the_excerpt( $p ) ), 30 ),
					'c' => '',
				);
			}
		}
		usort( $out, function ( $a, $b ) {
			return strcmp( $a['s'], $b['s'] );
		} );
		return $out;
	}

	protected function render() {
		$s      = $this->s();
		$events = $this->events( $s );
		$now    = current_time( 'timestamp' ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp
		$cfg    = array(
			'ev'     => $events,
			'view'   => 'list' === $s['view'] ? 'list' : 'month',
			'week'   => (int) get_option( 'start_of_week', 0 ),
			'past'   => self::on( $s, 'past' ),
			'n'      => max( 1, (int) $s['list_count'] ),
			'today'  => wp_date( 'Y-m-d' ),
			'txt'    => array(
				'prev'   => __( 'Previous month', 'terra-firma' ),
				'next'   => __( 'Next month', 'terra-firma' ),
				'today'  => __( 'Today', 'terra-firma' ),
				'allday' => __( 'All day', 'terra-firma' ),
				'none'   => __( 'No events.', 'terra-firma' ),
				'more'   => __( '+%d more', 'terra-firma' ),
				'events' => __( '%d events', 'terra-firma' ),
				'event'  => __( '1 event', 'terra-firma' ),
				'close'  => __( 'Close', 'terra-firma' ),
			),
		);
		echo '<div class="tf-cal" data-tf-calendar="' . esc_attr( wp_json_encode( $cfg ) ) . '">';
		echo '<div class="tf-cal-head"><div class="tf-cal-nav"><button type="button" class="tf-cal-prev" aria-label="' . esc_attr( $cfg['txt']['prev'] ) . '" hidden>‹</button><h3 class="tf-cal-title" aria-live="polite"></h3><button type="button" class="tf-cal-next" aria-label="' . esc_attr( $cfg['txt']['next'] ) . '" hidden>›</button><button type="button" class="tf-cal-today" hidden>' . esc_html( $cfg['txt']['today'] ) . '</button></div>';
		if ( self::on( $s, 'switch' ) ) {
			echo '<div class="tf-cal-views" role="group" aria-label="' . esc_attr__( 'View', 'terra-firma' ) . '" hidden><button type="button" data-view="month" aria-pressed="false">' . esc_html__( 'Month', 'terra-firma' ) . '</button><button type="button" data-view="list" aria-pressed="false">' . esc_html__( 'List', 'terra-firma' ) . '</button></div>';
		}
		echo '</div><div class="tf-cal-body">';
		// Without JavaScript: a plain list of upcoming events.
		$shown = 0;
		echo '<ul class="tf-cal-list">';
		foreach ( $events as $e ) {
			if ( strtotime( $e['e'] ? $e['e'] : $e['s'] ) < $now - DAY_IN_SECONDS || $shown >= $cfg['n'] ) {
				continue;
			}
			$shown++;
			echo '<li class="tf-cal-li"><time datetime="' . esc_attr( $e['s'] ) . '">' . esc_html( wp_date( get_option( 'date_format', 'F j, Y' ), strtotime( $e['s'] ) ) ) . '</time> ';
			echo $e['u'] ? '<a href="' . esc_url( $e['u'] ) . '">' . esc_html( $e['t'] ) . '</a>' : esc_html( $e['t'] );
			echo '</li>';
		}
		if ( ! $shown ) {
			echo '<li class="tf-cal-li">' . esc_html( $cfg['txt']['none'] ) . '</li>';
		}
		echo '</ul></div></div>';
	}
}
