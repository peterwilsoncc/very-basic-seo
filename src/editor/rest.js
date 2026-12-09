/**
 * The post's Very Basic SEO field in the REST API.
 *
 * The plugin's settings for a post are in a field of their own rather than in
 * the post's meta: they hold `%%placeholder%%` templates and settings whose
 * rendered result is the part that is public, so each is sent as
 * `{ raw, rendered }`. The raw value is only sent to users who can edit the
 * post. See `inc/rest.php`.
 *
 * @type {string}
 */
export const REST_FIELD = 'very_basic_seo';
