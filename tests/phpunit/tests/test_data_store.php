<?php
/**
 * Test the plugin's data store.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Tests;

use PWCC\VeryBasicSEO\DataStore;
use PWCC\VeryBasicSEO\Robots;

/**
 * Test the plugin's data store.
 *
 * The store is derived from the post and term meta, holding a row only for
 * the objects that override their default. These cover the two things that
 * make it safe to read instead of the meta: every write to the meta reaches
 * it, whatever route the write takes, and a deleted object takes its row with
 * it. The rest covers the table itself, and rebuilding it from the meta.
 */
class Test_Data_Store extends Test_Case {

	/**
	 * Taxonomy used by the test class.
	 *
	 * @var string
	 */
	const TAXONOMY = 'vbs_index_tax';

	/**
	 * Register the test taxonomy.
	 */
	public function set_up() {
		parent::set_up();

		register_taxonomy( self::TAXONOMY, 'post', array( 'public' => true ) );
	}

	/**
	 * Test the store's table is installed.
	 */
	public function test_table_is_installed() {
		$this->assertTrue( DataStore\is_installed( true ), 'The store table should exist.' );
	}

	/**
	 * Test the table's columns are the ENUMs the queries rely on.
	 *
	 * The directive column holds the value a setting comes to rather than a
	 * flag, so a row reading `noindex` is a hidden object. The object type is
	 * what keeps a post and a term of the same ID apart.
	 */
	public function test_table_columns() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table, which nothing caches.
		$columns = $wpdb->get_results( "SHOW COLUMNS FROM {$wpdb->prefix}very_basic_seo_robots", OBJECT_K );

		$this->assertSame( "enum('user','post','term')", $columns['object_type']->Type, 'The object type should name the three types.' );
		$this->assertSame( "enum('index','noindex')", $columns['directive']->Type, 'The directive should name the two values a setting is stored as.' );
		$this->assertSame( 'PRI', $columns['object_type']->Key, 'The object type should lead the primary key.' );
		$this->assertSame( 'PRI', $columns['object_id']->Key, 'The object ID should be in the primary key.' );
	}

	/**
	 * Test a post's setting is indexed when it is set.
	 *
	 * @dataProvider data_post_setting_is_indexed
	 *
	 * @param bool|null $set      The setting to store.
	 * @param string    $expected The directive the index should hold.
	 */
	public function test_post_setting_is_indexed( $set, $expected ) {
		$post_id = self::factory()->post->create();

		Robots\set_post_robots_setting( $post_id, 'noindex', $set );

		$this->assertSame( $expected, DataStore\get_object_directive( 'post', $post_id ) );
	}

	/**
	 * Data provider for test_post_setting_is_indexed.
	 *
	 * @return array[] Test data.
	 */
	public function data_post_setting_is_indexed() {
		return array(
			'noindex'    => array( true, 'noindex' ),
			'index'      => array( false, 'index' ),
			'no setting' => array( null, '' ),
		);
	}

	/**
	 * Test a post's row is removed when its setting goes back to the default.
	 */
	public function test_post_setting_removed_from_index() {
		$post_id = self::factory()->post->create();

		Robots\set_post_robots_setting( $post_id, 'noindex', true );
		$this->assertSame( 'noindex', DataStore\get_object_directive( 'post', $post_id ), 'The setting should be indexed.' );

		Robots\set_post_robots_setting( $post_id, 'noindex', null );
		$this->assertSame( '', DataStore\get_object_directive( 'post', $post_id ), 'The default should hold no row.' );
	}

	/**
	 * Test a meta write the plugin didn't make reaches the index.
	 *
	 * The index is hooked to the meta rather than to the plugin's setters, so
	 * a migration, an import or another plugin writing the meta directly
	 * keeps it in step.
	 */
	public function test_direct_meta_write_is_indexed() {
		$post_id  = self::factory()->post->create();
		$meta_key = Robots\get_directive_meta_key( 'noindex' );

		update_post_meta( $post_id, $meta_key, 'noindex' );
		$this->assertSame( 'noindex', DataStore\get_object_directive( 'post', $post_id ), 'A direct write should be indexed.' );

		delete_post_meta( $post_id, $meta_key );
		$this->assertSame( '', DataStore\get_object_directive( 'post', $post_id ), 'A direct delete should clear the row.' );
	}

	/**
	 * Test a meta value that isn't stored isn't indexed either.
	 *
	 * A value that is neither of the directives is the default, which
	 * `Robots\prevent_storing_default()` deletes rather than stores. The
	 * index has to follow the meta rather than the value it was handed.
	 */
	public function test_unstored_meta_value_is_not_indexed() {
		$post_id  = self::factory()->post->create();
		$meta_key = Robots\get_directive_meta_key( 'noindex' );

		update_post_meta( $post_id, $meta_key, 'noindex' );
		update_post_meta( $post_id, $meta_key, 'nonsense' );

		$this->assertSame( '', get_post_meta( $post_id, $meta_key, true ), 'The meta should not have been stored.' );
		$this->assertSame( '', DataStore\get_object_directive( 'post', $post_id ), 'The index should not hold the row either.' );
	}

	/**
	 * Test a term's setting is indexed.
	 */
	public function test_term_setting_is_indexed() {
		$term_id = self::factory()->term->create( array( 'taxonomy' => self::TAXONOMY ) );

		Robots\set_term_robots_setting( $term_id, 'noindex', true );
		$this->assertSame( 'noindex', DataStore\get_object_directive( 'term', $term_id ), 'The term setting should be indexed.' );

		Robots\set_term_robots_setting( $term_id, 'noindex', null );
		$this->assertSame( '', DataStore\get_object_directive( 'term', $term_id ), 'The default should hold no row.' );
	}

	/**
	 * Test a post and a term of the same ID are indexed separately.
	 *
	 * Posts and terms number from one apiece, so they collide constantly. The
	 * object type column is what keeps them apart.
	 */
	public function test_post_and_term_of_same_id_do_not_collide() {
		global $wpdb;

		$post_id = self::factory()->post->create();

		// A term carrying the post's ID, which the factory cannot be asked for.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Building a term the factory cannot be asked for.
		$wpdb->insert(
			$wpdb->terms,
			array(
				'term_id' => $post_id,
				'name'    => 'Collision',
				'slug'    => "collision-{$post_id}",
			)
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Building a term the factory cannot be asked for.
		$wpdb->insert(
			$wpdb->term_taxonomy,
			array(
				'term_id'     => $post_id,
				'taxonomy'    => self::TAXONOMY,
				'description' => '',
				'parent'      => 0,
				'count'       => 0,
			)
		);
		clean_term_cache( $post_id, self::TAXONOMY );

		Robots\set_post_robots_setting( $post_id, 'noindex', true );
		Robots\set_term_robots_setting( $post_id, 'noindex', false );

		$this->assertSame( 'noindex', DataStore\get_object_directive( 'post', $post_id ), 'The post should keep its own directive.' );
		$this->assertSame( 'index', DataStore\get_object_directive( 'term', $post_id ), 'The term should keep its own directive.' );
	}

	/**
	 * Test a deleted post takes its row with it.
	 */
	public function test_deleted_post_leaves_no_row() {
		$post_id = self::factory()->post->create();

		Robots\set_post_robots_setting( $post_id, 'noindex', true );
		wp_delete_post( $post_id, true );

		$this->assertSame( '', DataStore\get_object_directive( 'post', $post_id ) );
	}

	/**
	 * Test a trashed post keeps its row.
	 *
	 * A trashed post is out of the sitemap by its status, and is given its
	 * setting back when it is restored.
	 */
	public function test_trashed_post_keeps_its_row() {
		$post_id = self::factory()->post->create();

		Robots\set_post_robots_setting( $post_id, 'noindex', true );
		wp_trash_post( $post_id );

		$this->assertSame( 'noindex', DataStore\get_object_directive( 'post', $post_id ) );
	}

	/**
	 * Test a deleted term takes its row with it.
	 *
	 * Core deletes the rows of `wp_term_relationships` naming a term, but not
	 * those naming it as an object, which is why the index has a hook of its
	 * own for this rather than leaving it to the meta.
	 */
	public function test_deleted_term_leaves_no_row() {
		$term_id = self::factory()->term->create( array( 'taxonomy' => self::TAXONOMY ) );

		Robots\set_term_robots_setting( $term_id, 'noindex', true );
		wp_delete_term( $term_id, self::TAXONOMY );

		$this->assertSame( '', DataStore\get_object_directive( 'term', $term_id ) );
	}

	/**
	 * Test a deleted user takes any row with it.
	 *
	 * Nothing writes a user's row yet, so one is written here: the hook is in
	 * place for an author archive to use the index later.
	 */
	public function test_deleted_user_leaves_no_row() {
		$user_id = self::factory()->user->create();

		DataStore\set_object_directive( 'user', $user_id, 'noindex' );
		$this->assertSame( 'noindex', DataStore\get_object_directive( 'user', $user_id ), 'The row should have been written.' );

		wp_delete_user( $user_id );

		$this->assertSame( '', DataStore\get_object_directive( 'user', $user_id ) );
	}

	/**
	 * Test the store refuses what it cannot hold.
	 *
	 * @dataProvider data_store_refuses_invalid_rows
	 *
	 * @param string $object_type The object type.
	 * @param int    $object_id   The object ID.
	 * @param string $directive   The directive.
	 */
	public function test_store_refuses_invalid_rows( $object_type, $object_id, $directive ) {
		$this->assertFalse( DataStore\set_object_directive( $object_type, $object_id, $directive ) );
	}

	/**
	 * Data provider for test_store_refuses_invalid_rows.
	 *
	 * @return array[] Test data.
	 */
	public function data_store_refuses_invalid_rows() {
		return array(
			'unknown object type' => array( 'comment', 1, 'noindex' ),
			'unknown directive'   => array( 'post', 1, 'nofollow' ),
			'no object'           => array( 'post', 0, 'noindex' ),
		);
	}

	/**
	 * Test the store is rebuilt from the meta.
	 *
	 * The table is emptied behind the store's back, as a database restored
	 * from a dump taken before it existed would leave it.
	 */
	public function test_reindex_rebuilds_from_meta() {
		global $wpdb;

		$noindexed = self::factory()->post->create();
		$indexed   = self::factory()->post->create();
		$term_id   = self::factory()->term->create( array( 'taxonomy' => self::TAXONOMY ) );

		Robots\set_post_robots_setting( $noindexed, 'noindex', true );
		Robots\set_post_robots_setting( $indexed, 'noindex', false );
		Robots\set_term_robots_setting( $term_id, 'noindex', true );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table, which nothing caches.
		$wpdb->query( "DELETE FROM {$wpdb->prefix}very_basic_seo_robots" );

		$this->assertSame( 0, DataStore\count_rows(), 'The store should have been emptied.' );

		$written = DataStore\reindex();

		$this->assertSame( 2, $written['post'], 'Both posts should have been indexed.' );
		$this->assertSame( 1, $written['term'], 'The term should have been indexed.' );
		$this->assertSame( 'noindex', DataStore\get_object_directive( 'post', $noindexed ), 'The hidden post should be back.' );
		$this->assertSame( 'index', DataStore\get_object_directive( 'post', $indexed ), 'The shown post should be back.' );
		$this->assertSame( 'noindex', DataStore\get_object_directive( 'term', $term_id ), 'The term should be back.' );
	}

	/**
	 * Test the store and the meta agree on how many rows there should be.
	 */
	public function test_counts_agree_with_the_meta() {
		$post_id = self::factory()->post->create();
		$term_id = self::factory()->term->create( array( 'taxonomy' => self::TAXONOMY ) );

		Robots\set_post_robots_setting( $post_id, 'noindex', true );
		Robots\set_term_robots_setting( $term_id, 'noindex', false );

		$this->assertSame( DataStore\count_stored_settings(), DataStore\count_rows() );
	}
}
