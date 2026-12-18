<?php
/*
 * This class will run only on admin section
 */
namespace UmpRb\Admin;

class Main
{
    private $addOnSlug            = 'ump_rb';// add-on slug ( used in url, magic feature listing )

    /**
		 * @param none
		 * @return none
		 */
    public function __construct()
    {
        // admin settings page
        add_filter( 'ihc_magic_feature_list', [ $this, 'addMagicFeatureItem' ], 1, 1 );
        // settings page
        add_action( 'ump_print_admin_page', [ $this, 'printSettingsPage' ], 1, 1 );
        // style & js stuff
        add_action( 'admin_enqueue_scripts', [ $this, 'styleAndScripts' ] );

    }

    /**
		 * @param array
		 * @return array
		 */
    public function addMagicFeatureItem( $items=[] )
    {
        $items[ $this->addOnSlug ] = array(
                'label'						=> __( 'Redirect Back', 'ump_rb' ),
                'link' 						=> (defined('IHCACTIVATEDMODE') && IHCACTIVATEDMODE) ? admin_url('admin.php?page=ihc_manage&tab=' . $this->addOnSlug ) : '',
                'icon'						=> 'fa-' . $this->addOnSlug . '-ihc',
                'extra_class' 		=> 'iump-' . $this->addOnSlug . '-box',
                'description'			=> esc_html__('Redirect members to previous restricted page after Login or Register step', 'ump_rb'),
                'enabled'					=> ihc_is_magic_feat_active( $this->addOnSlug ),
        );

        return $items;
    }

    /**
		 * @param string
		 * @return none
		 */
    public function printSettingsPage( $tab='' )
    {
        if ( $tab != $this->addOnSlug ){
            return;
        }
        ihc_save_update_metas( $this->addOnSlug );//save update metas
        $view = new \UmpRb\View();
        $data = ihc_return_meta_arr( $this->addOnSlug );
        echo $view->setTemplate( UMP_RB_DIR . 'views/admin.php' )
                  ->setContentData( $data )
                  ->getOutput();
    }


    /**
		 * @param none
		 * @return none
		 */
    public function styleAndScripts()
    {
        if ( isset( $_GET['page'] ) && $_GET['page'] == 'ihc_manage' ){
            wp_enqueue_style( $this->addOnSlug . '-admin-style', UMP_RB_URL . 'assets/css/admin.css' );
        }
    }


}
