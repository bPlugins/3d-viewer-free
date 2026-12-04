<?php

namespace BP3D;

if ( ! defined( 'ABSPATH' ) ) { exit; }

if ( ! class_exists( __NAMESPACE__ . '\Deal' ) ) {

    /**
     * Holds the current sale and adds its page under the 3D Viewer menu while the sale runs.
     * The menu page, its React app (bpl-tools DealPage) and every promotion in Promo read the sale from here.
     */
    class Deal {
        /** Admin page slug. Contains '3d-viewer', which BP3DAdmin::enqueue_admin_scripts() checks for. */
        const SLUG = '3d-viewer-deal';

        /** Parent menu of the sale page. */
        const PARENT = 'edit.php?post_type=bp3d-model-viewer';

        /** Last second of the sale. */
        const END = '2026-12-07 23:59:59 UTC';

        /** Discount percentage. */
        const DISCOUNT = 45;

        /**
         * Bigger discount for lifetime plans, for the "up to" version of the sale; 0 turns it off.
         * Set it to 60 and the sale reads "Up to 60%": lifetime plans get 60% off, yearly and monthly keep DISCOUNT.
         */
        const UP_TO = 0;

        /** Coupon passed to the checkout. */
        const COUPON = 'BFCM2026';

        /** Hook suffix of the sale page, set once the menu is registered. */
        private static $hook = '';

        public function __construct() {
            // After BP3DAdmin's submenus (priority 15).
            add_action( 'admin_menu', [ $this, 'admin_menu' ], 20 );
        }

        /**
         * Unix timestamp of the end of the sale.
         */
        public static function endTime(): int {
            return (int) strtotime( self::END );
        }

        /**
         * Whether the sale should be shown: it has not ended and the site is not on Pro.
         */
        public static function isActive(): bool {
            if ( time() > self::endTime() ) {
                return false;
            }

            if ( ! function_exists( 'is_plugin_active' ) ) {
                require_once ABSPATH . 'wp-admin/includes/plugin.php';
            }

            return ! is_plugin_active( '3d-viewer-premium/3d-viewer-premium.php' );
        }

        /**
         * Whether the "up to" version of the sale is on.
         */
        public static function isUpTo(): bool {
            return self::UP_TO > self::DISCOUNT;
        }

        /**
         * The discount as it reads inside a sentence: "45%" or "up to 60%".
         */
        public static function offText(): string {
            return self::isUpTo()
                /* translators: %d: Lifetime discount percentage. */
                ? sprintf( __( 'up to %d%%', '3d-viewer' ), self::UP_TO )
                /* translators: %d: Discount percentage. */
                : sprintf( __( '%d%%', '3d-viewer' ), self::DISCOUNT );
        }

        /**
         * Address of the sale page: edit.php?post_type=bp3d-model-viewer&page=3d-viewer-deal.
         */
        public static function url(): string {
            $base = false === strpos( self::PARENT, '.php' ) ? 'admin.php' : self::PARENT;

            return add_query_arg( 'page', self::SLUG, admin_url( $base ) );
        }

        /**
         * Hook suffix of the sale page, or '' while the sale is off.
         */
        public static function hook(): string {
            return self::$hook;
        }

        /**
         * Whether the current request is the sale page.
         */
        public static function isPage(): bool {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen check, no state change.
            return isset( $_GET['page'] ) && self::SLUG === sanitize_key( wp_unslash( $_GET['page'] ) );
        }

        /**
         * Adds the sale submenu page.
         */
        public function admin_menu(): void {
            if ( ! self::isActive() ) {
                return;
            }

            $badge = self::isUpTo()
                /* translators: %d: Lifetime discount percentage. */
                ? sprintf( __( 'UP TO %d%%', '3d-viewer' ), self::UP_TO )
                /* translators: %d: Discount percentage. */
                : sprintf( __( '%d%% OFF', '3d-viewer' ), self::DISCOUNT );

            self::$hook = (string) add_submenu_page(
                self::PARENT,
                __( 'Black Friday Deal - 3D Viewer', '3d-viewer' ),
                esc_html__( 'Black Friday', '3d-viewer' ) . ' <span style="display:inline-block;margin-left:2px;padding:0 5px;border-radius:9px;background:#7047eb;color:#fff;font-size:9px;font-weight:700;line-height:17px;vertical-align:1px;">' . esc_html( $badge ) . '</span>',
                'manage_options',
                self::SLUG,
                [ $this, 'render_page' ]
            );
        }

        /**
         * Renders the container for the sale page React app (src/admin/dashboard/admin.tsx).
         */
        public function render_page(): void {
            $info = [
                'version'      => BP3D_VERSION,
                'endTime'      => self::endTime() * 1000,
                'discount'     => self::DISCOUNT,
                'upTo'         => self::isUpTo() ? self::UP_TO : 0,
                'coupon'       => self::COUPON,
                'dashboardUrl' => admin_url( 'edit.php?post_type=bp3d-model-viewer&page=3d-viewer#/welcome' ),
            ];
            ?>
            <div id="bp3dDeal" data-info="<?php echo esc_attr( wp_json_encode( $info ) ); ?>"></div>
            <?php
        }
    }

    new Deal();
}
