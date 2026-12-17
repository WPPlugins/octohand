<?php
/**
 * The Events Calendar tools, through its REST API (tribe/events/v1).
 *
 * @package Octohand
 */

namespace Octohand\Tools\Catalog;

use Octohand\Tools\Registry;
use Octohand\Tools\Rest;
use Octohand\Tools\S;
use Octohand\Tools\ToolError;

defined( 'ABSPATH' ) || exit;

final class Events {

	const NS = '/tribe/events/v1';

	public static function active() {
		return class_exists( 'Tribe__Events__Main' );
	}

	private static function add( $name, array $spec ) {
		Registry::add(
			$name,
			$spec + array(
				'group' => 'events',
				'when'  => array( __CLASS__, 'active' ),
				'cap'   => 'read' === ( $spec['level'] ?? 'read' ) ? 'read' : 'edit_tribe_events',
			)
		);
	}

	public static function event( $e ) {
		$venue = ! empty( $e['venue'] ) && is_array( $e['venue'] ) ? $e['venue'] : null;
		return array(
			'id'         => (int) $e['id'],
			'title'      => html_entity_decode( (string) $e['title'], ENT_QUOTES, 'UTF-8' ),
			'status'     => $e['status'],
			'start_date' => $e['start_date'],
			'end_date'   => $e['end_date'],
			'all_day'    => (bool) $e['all_day'],
			'timezone'   => $e['timezone'] ?? '',
			'cost'       => $e['cost'] ?? '',
			'website'    => $e['website'] ?? '',
			'featured'   => (bool) ( $e['featured'] ?? false ),
			'venue'      => $venue ? array(
				'id'   => (int) $venue['id'],
				'name' => $venue['venue'],
				'city' => $venue['city'] ?? '',
			) : null,
			'organizers' => array_map(
				static function ( $o ) {
					return array(
						'id'   => (int) $o['id'],
						'name' => $o['organizer'],
					);
				},
				! empty( $e['organizer'] ) ? (array) $e['organizer'] : array()
			),
			'categories' => wp_list_pluck( (array) ( $e['categories'] ?? array() ), 'name' ),
			'url'        => $e['url'],
		);
	}

	private static function event_body( array $a ) {
		$body = Rest::pick_filled( $a, array( 'title', 'description', 'start_date', 'end_date', 'all_day', 'cost', 'url' => 'website', 'status', 'timezone', 'featured', 'venue', 'organizer', 'categories', 'tags' ) );
		if ( isset( $body['description'] ) ) {
			$body['description'] = wp_kses_post( $body['description'] );
		}
		return $body;
	}

	public static function register() {
		$event_props = array(
			'title'       => S::str( 'Event title.' ),
			'description' => S::str( 'Description (HTML).' ),
			'start_date'  => S::str( 'Start, "YYYY-MM-DD HH:MM:SS" in the event timezone.' ),
			'end_date'    => S::str( 'End, same format.' ),
			'all_day'     => S::bool( 'All-day event.' ),
			'timezone'    => S::str( 'Timezone, e.g. Europe/Berlin (default: site timezone).' ),
			'cost'        => S::str( 'Cost, e.g. "10" or "Free".' ),
			'url'         => S::str( 'Event website.' ),
			'status'      => S::str( 'Status.', array( 'publish', 'draft', 'pending', 'private' ) ),
			'featured'    => S::bool( 'Featured event.' ),
			'venue'       => S::int( 'Venue ID.' ),
			'organizer'   => S::ints( 'Organizer IDs.' ),
			'categories'  => S::ints( 'Event category IDs.' ),
			'tags'        => S::ints( 'Tag IDs.' ),
		);

		self::add(
			'wp_tec_list_events',
			array(
				'title' => 'List events',
				'desc'  => 'Lists events, soonest first. By default only upcoming events; pass start_date to look further back. Filter by venue, organizer, category, tag, featured or search text. At most 50 per page.',
				'props' => array(
					'search'     => S::str( 'Search text.' ),
					'start_date' => S::str( 'Events ending after this date (YYYY-MM-DD).' ),
					'end_date'   => S::str( 'Events starting before this date.' ),
					'venue'      => S::int( 'Venue ID.' ),
					'organizer'  => S::int( 'Organizer ID.' ),
					'categories' => S::ints( 'Event category IDs.' ),
					'tags'       => S::ints( 'Tag IDs.' ),
					'featured'   => S::bool( 'Only featured events.' ),
					'status'     => S::str( 'Status.', array( 'publish', 'draft', 'pending', 'private' ) ),
				) + S::paging( 20, 50 ),
				'run'   => static function ( $a ) {
					$params = Rest::pick( $a, array( 'search', 'start_date', 'end_date', 'venue', 'organizer', 'categories', 'tags', 'featured', 'status', 'per_page', 'page' ) ) + array( 'per_page' => 20 );
					$data   = Rest::get( self::NS . '/events', $params );
					return array(
						'events'      => array_map( array( __CLASS__, 'event' ), (array) ( $data['events'] ?? array() ) ),
						'total'       => (int) ( $data['total'] ?? 0 ),
						'total_pages' => (int) ( $data['total_pages'] ?? 0 ),
						'page'        => (int) ( $params['page'] ?? 1 ),
					);
				},
			)
		);
		self::add(
			'wp_tec_get_event',
			array(
				'title'    => 'Get event',
				'desc'     => 'Gets one event with its full description, venue, organizers, categories and cost.',
				'props'    => array( 'id' => S::int( 'Event ID.' ) ),
				'required' => array( 'id' ),
				'run'      => static function ( $a ) {
					$e                = Rest::get( self::NS . '/events/' . $a['id'] );
					$out              = self::event( $e );
					$out['description'] = $e['description'];
					return $out;
				},
			)
		);
		self::add(
			'wp_tec_create_event',
			array(
				'level'    => 'write',
				'title'    => 'Create event',
				'desc'     => 'Creates an event (draft unless you pass status). Create the venue and organizers first if they do not exist yet.',
				'props'    => $event_props,
				'required' => array( 'title', 'start_date', 'end_date' ),
				'draft'    => true,
				'track'    => array( 'post', 'create', 'id' ),
				'run'      => static function ( $a ) {
					return self::event( Rest::post( self::NS . '/events', self::event_body( $a ) + array( 'status' => 'draft' ) ) );
				},
			)
		);
		self::add(
			'wp_tec_update_event',
			array(
				'level'    => 'write',
				'title'    => 'Update event',
				'no_publish' => true,
				'desc'     => 'Changes only the event fields you pass: dates, venue, organizers, cost, status and so on.',
				'props'    => array( 'id' => S::int( 'Event ID.' ) ) + $event_props,
				'required' => array( 'id' ),
				'track'    => array( 'post', 'update', 'id' ),
				'run'      => static function ( $a ) {
					$body = self::event_body( $a );
					if ( ! $body ) {
						throw new ToolError( 'Nothing to update.' );
					}
					return self::event( Rest::post( self::NS . '/events/' . $a['id'], $body ) );
				},
			)
		);
		self::add(
			'wp_tec_delete_event',
			array(
				'level'       => 'write',
				'title'       => 'Delete event',
				'desc'        => 'Moves an event to the trash. It can be restored from the trash or with wp_rollback_change.',
				'props'       => array( 'id' => S::int( 'Event ID.' ) ),
				'required'    => array( 'id' ),
				'destructive' => true,
				'track'       => array( 'post', 'delete', 'id' ),
				'run'         => static function ( $a ) {
					Rest::delete( self::NS . '/events/' . $a['id'] );
					return array(
						'deleted' => true,
						'id'      => (int) $a['id'],
						'trashed' => true,
					);
				},
			)
		);

		$venue = static function ( $v ) {
			return array(
				'id'       => (int) $v['id'],
				'venue'    => $v['venue'],
				'address'  => $v['address'] ?? '',
				'city'     => $v['city'] ?? '',
				'state'    => $v['stateprovince'] ?? ( $v['state'] ?? '' ),
				'zip'      => $v['zip'] ?? '',
				'country'  => $v['country'] ?? '',
				'phone'    => $v['phone'] ?? '',
				'website'  => $v['website'] ?? '',
				'url'      => $v['url'] ?? '',
			);
		};
		$organizer = static function ( $o ) {
			return array(
				'id'        => (int) $o['id'],
				'organizer' => $o['organizer'],
				'email'     => $o['email'] ?? '',
				'phone'     => $o['phone'] ?? '',
				'website'   => $o['website'] ?? '',
			);
		};
		$lister = static function ( $kind, $shape ) {
			return static function ( $a ) use ( $kind, $shape ) {
				$params = Rest::pick( $a, array( 'search', 'per_page', 'page' ) ) + array( 'per_page' => 20 );
				$data   = Rest::get( self::NS . '/' . $kind, $params );
				return array(
					$kind   => array_map( $shape, (array) ( $data[ $kind ] ?? array() ) ),
					'total' => (int) ( $data['total'] ?? 0 ),
				);
			};
		};
		$search = array( 'search' => S::str( 'Search text.' ) ) + S::paging( 20, 50 );

		self::add(
			'wp_tec_list_venues',
			array(
				'title' => 'List venues',
				'desc'  => 'Lists event venues with addresses. Use the ID when creating events.',
				'props' => $search,
				'run'   => $lister( 'venues', $venue ),
			)
		);
		self::add(
			'wp_tec_get_venue',
			array(
				'title'    => 'Get venue',
				'desc'     => 'Gets one venue with its address, phone and map coordinates.',
				'props'    => array( 'id' => S::int( 'Venue ID.' ) ),
				'required' => array( 'id' ),
				'run'      => static function ( $a ) {
					return WooCommerce::clean( Rest::get( self::NS . '/venues/' . $a['id'] ) );
				},
			)
		);
		self::add(
			'wp_tec_create_venue',
			array(
				'level'    => 'write',
				'title'    => 'Create venue',
				'desc'     => 'Creates an event venue.',
				'props'    => array(
					'venue'    => S::str( 'Venue name.' ),
					'address'  => S::str( 'Street address.' ),
					'city'     => S::str( 'City.' ),
					'state'    => S::str( 'State or province.' ),
					'zip'      => S::str( 'Postcode.' ),
					'country'  => S::str( 'Country.' ),
					'phone'    => S::str( 'Phone.' ),
					'url'      => S::str( 'Website.' ),
				),
				'required' => array( 'venue' ),
				'track'    => array( 'post', 'create', 'id' ),
				'run'      => static function ( $a ) use ( $venue ) {
					$body = Rest::pick_filled( $a, array( 'venue', 'address', 'city', 'state' => 'stateprovince', 'zip', 'country', 'phone', 'url' => 'website' ) );
					return $venue( Rest::post( self::NS . '/venues', $body + array( 'status' => 'publish' ) ) );
				},
			)
		);
		self::add(
			'wp_tec_list_organizers',
			array(
				'title' => 'List organizers',
				'desc'  => 'Lists event organizers. Use the IDs when creating events.',
				'props' => $search,
				'run'   => $lister( 'organizers', $organizer ),
			)
		);
		self::add(
			'wp_tec_create_organizer',
			array(
				'level'    => 'write',
				'title'    => 'Create organizer',
				'desc'     => 'Creates an event organizer.',
				'props'    => array(
					'organizer' => S::str( 'Organizer name.' ),
					'email'     => S::str( 'Email.' ),
					'phone'     => S::str( 'Phone.' ),
					'url'       => S::str( 'Website.' ),
				),
				'required' => array( 'organizer' ),
				'track'    => array( 'post', 'create', 'id' ),
				'run'      => static function ( $a ) use ( $organizer ) {
					$body = Rest::pick_filled( $a, array( 'organizer', 'email', 'phone', 'url' => 'website' ) );
					return $organizer( Rest::post( self::NS . '/organizers', $body + array( 'status' => 'publish' ) ) );
				},
			)
		);
	}
}
