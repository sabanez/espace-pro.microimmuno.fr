<?php
/*
 * Run on public section
 */
namespace UmpRb;

class Main
{
		/**
		 * @var string
		 */
		private $addOnSlug 					= 'ump_rb';
		/**
		 * @var string
		 */
		private $cookieName 				= 'ump_rb';

		/**
		 * @param none
		 * @return none
		 */
    public function __construct()
    {
        add_filter( 'ihc_default_options_group_filter', [ $this, 'options' ], 1, 2 );
        add_filter( 'ihc_is_magic_feat_active_filter', [ $this, 'isMagicFeatActive' ], 1, 2 );

        if ( !get_option('ump_rb-enabled') ){
            return;
        }

				add_filter( 'ump_public_filter_post_id_on_redirect_after_login', [ $this, 'afterLogin' ], 999, 1 );
				add_filter( 'ump_public_filter_redirect_page_after_register', [ $this, 'afterRegister' ], 999, 1 );

				//
				add_filter( 'filter_on_ihc_link_to_redirect', [ $this, 'onPageContent' ], 999, 4 );
				add_filter( 'ump_filter_block_url_redirect_link', [ $this, 'onLockRules' ], 99, 2 );
				add_filter( 'filter_on_ihc_block_url', [ $this, 'onPageContent' ], 999, 4 );

    }

		/**
		 * @param array
		 * @param string
		 * @return array
		 */
		public function options( $options=[], $type='' )
    {

        if ( $this->addOnSlug == $type ){
            return [
                'ump_rb-enabled'         		=> 0,
            ];
        }
        return $options;
    }

		/**
		 * @param bool
 		 * @param string
		 * @return bool
		 */
    public function isMagicFeatActive( $isActive=false, $type='' )
    {
        if ( $this->addOnSlug != $type ){
            return $isActive;
        }
        // check if is active ...
        $settings = ihc_return_meta_arr( $this->addOnSlug );
        if ( !empty( $settings['ump_rb-enabled'] ) ){
            return true;
        }
        return false;
    }

		/**
		 * @param array
		 * @return array
		 */
		public function registerOptinType( $array=[] )
		{
				$array['ump_rb'] = 'Redirect Back';
				return $array;
		}

		/**
		 * @param string
		 * @param object
		 * @param array
		 * @param int
		 * @return string
		 */
		public function onPageContent( $redirectLink='', $current_user=null, $target_users=[], $postId=0 )
		{
				$this->setCookie( $postId );
				return $redirectLink;
		}

		/**
		 * @param string
		 * @param object
		 * @return string
		 */
		public function onLockRules( $redirectLink='', $postId=0 )
		{

				$this->setCookie( $postId );
				return $redirectLink;
		}

		/**
		 * @param none
		 * @return none
		 */
		public function setCookie( $postId=0 )
		{
				global $current_user;
				if ( !empty( $current_user->ID ) ){
						// user is logged
						return;
				}

				if ( $postId == 0 ){
						return;
				}

				if ( isset( $_COOKIE[ $this->cookieName ] ) ){
						// already we have a value into cookie, so we check if the current post isnt one of the ump pages
						$defaultUmpPages = \Ihc_Db::getUmpDefaultPages();
						foreach ( $defaultUmpPages as $umpPage ){
								if ( (int)$umpPage === (int)$postId ){
										return;
								}
						}
				}

				setcookie( $this->cookieName, $postId, time() + 24 * 60 * 60, '/' );

		}

		/**
		 * @param int
		 * @return int
		 */
		public function afterLogin( $postId=0 )
		{
				if ( empty( $_COOKIE[$this->cookieName] ) ){
						return $postId;
				}

				return $_COOKIE[$this->cookieName];
		}

		/**
		 * @param int
		 * @return int
		 */
		public function afterRegister( $postId=0 )
		{
				global $current_user;
				if ( empty( $current_user->ID ) ){
						return $postId;
				}
				if ( empty( $_COOKIE[$this->cookieName] ) ){
						return $postId;
				}
				return $_COOKIE[$this->cookieName];
		}


}
