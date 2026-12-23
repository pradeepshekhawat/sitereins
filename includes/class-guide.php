<?php
/**
 * The "How it works" screen: a short guide for site owners.
 *
 * @package SiteReins
 */

namespace SiteReins;

defined( 'ABSPATH' ) || exit;

/**
 * Guide screen.
 */
class Guide {

	/**
	 * Prints the screen.
	 */
	public static function page() {
		Admin::guard();
		Admin::header( __( 'How SiteReins works', 'sitereins' ), 'sitereins-guide' );

		echo '<div class="sitereins-panel"><h2>' . esc_html__( 'Let AI work on your site. You hold the reins.', 'sitereins' ) . '</h2>';
		echo '<p>' . esc_html__( 'You talk to an AI app such as Claude, ChatGPT or Cursor. SiteReins lets it work on this site, but only as far as you allow.', 'sitereins' ) . '</p>';
		echo '<ol class="sitereins-flow">';
		self::step( __( 'You ask', 'sitereins' ), __( '"Set the Blue Mug to $12" in your AI app.', 'sitereins' ) );
		self::step( __( 'SiteReins checks', 'sitereins' ), __( 'May this agent do this? If not, it stops here.', 'sitereins' ) );
		self::step( __( 'You approve', 'sitereins' ), __( 'Risky actions wait until you click Approve. Others run at once.', 'sitereins' ) );
		self::step( __( 'It is logged', 'sitereins' ), __( 'You can always see who did what, and when.', 'sitereins' ) );
		echo '</ol></div>';

		echo '<div class="sitereins-columns"><div class="sitereins-panel"><h2>' . esc_html__( 'Start in 3 steps', 'sitereins' ) . '</h2><ol>';
		echo '<li>' . wp_kses_post( self::link( 'sitereins-agents&action=new', __( 'Create an agent', 'sitereins' ) ) ) . ' ' . esc_html__( 'and click "Read only" to begin with. For ChatGPT or claude.ai, use the Connect tab instead.', 'sitereins' ) . '</li>';
		echo '<li>' . esc_html__( 'Paste the config you get into your AI app, then restart the app.', 'sitereins' ) . '</li>';
		echo '<li>' . esc_html__( 'Ask: "What can you tell me about my site?" If it answers, you are connected.', 'sitereins' ) . '</li>';
		echo '</ol></div>';

		echo '<div class="sitereins-panel"><h2>' . esc_html__( 'The best way to use it', 'sitereins' ) . '</h2><ul class="ul-disc">';
		$tips = array(
			__( 'Make one agent for each app or job, such as "Store helper" or "Blog writer". You can then limit or revoke one without touching the others.', 'sitereins' ),
			__( 'Start with Read only. Add more ticks when you trust the results.', 'sitereins' ),
			__( 'Let it act as a user with a small role, such as Editor or Shop manager, not always as an administrator.', 'sitereins' ),
			__( 'Keep "Ask me before deletes and high-impact changes" on.', 'sitereins' ),
			__( 'Ask for drafts first, look at them, then ask to publish.', 'sitereins' ),
			__( 'Have a recent backup before you approve large changes.', 'sitereins' ),
			__( 'Look through the activity log once a week, and revoke agents you no longer use.', 'sitereins' ),
		);
		foreach ( $tips as $tip ) {
			echo '<li>' . esc_html( $tip ) . '</li>';
		}
		echo '</ul></div></div>';

		echo '<div class="sitereins-panel"><h2>' . esc_html__( 'Things to ask your AI', 'sitereins' ) . '</h2>';
		echo '<p>' . esc_html__( 'Say what you want, for which items, and what it must not touch. The agent needs the area in brackets.', 'sitereins' ) . '</p>';
		$prompts = array(
			array( __( 'Posts and pages', 'sitereins' ), __( 'Find posts not updated for a year and list what is out of date. Do not change anything.', 'sitereins' ) ),
			array( __( 'Posts and pages', 'sitereins' ), __( 'Write an About page in the style of my other pages and save it as a draft.', 'sitereins' ) ),
			array( __( 'Comments', 'sitereins' ), __( 'Go through the pending comments, tell me which are spam, and wait for my OK.', 'sitereins' ) ),
			array( __( 'Extensions, themes and updates', 'sitereins' ), __( 'Which updates are available? Explain the risks of each, so I can decide what to install.', 'sitereins' ) ),
		);
		if ( class_exists( 'WooCommerce' ) ) {
			$prompts[] = array( __( 'WooCommerce', 'sitereins' ), __( 'Compare this month\'s sales with last month and show my five best sellers.', 'sitereins' ) );
			$prompts[] = array( __( 'WooCommerce', 'sitereins' ), __( 'Which products are low in stock? Show a table with SKU and quantity.', 'sitereins' ) );
		}
		foreach ( $prompts as $prompt ) {
			echo '<div class="sitereins-prompt"><span class="sitereins-meta">[' . esc_html( $prompt[0] ) . ']</span><code>' . esc_html( $prompt[1] ) . '</code><button type="button" class="button button-small sitereins-copy">' . esc_html__( 'Copy', 'sitereins' ) . '</button></div>';
		}
		echo '</div>';

		echo '<div class="sitereins-panel"><h2>' . esc_html__( 'If something does not work', 'sitereins' ) . '</h2>';
		self::answer( __( 'The app cannot connect.', 'sitereins' ), __( 'Open the Connect tab and click "Check the connection". ChatGPT and claude.ai also need a public https site.', 'sitereins' ) );
		self::answer( __( 'The AI says it is not allowed.', 'sitereins' ), __( 'Open Agents > Edit and tick the area and the access it needs. The user it acts as must be allowed to do it too.', 'sitereins' ) );
		self::answer( __( 'Can it install updates or manage users?', 'sitereins' ), __( 'No. Extensions, themes, updates, users and critical settings can only be changed by you in wp-admin.', 'sitereins' ) );
		self::answer( __( 'The AI says it is waiting.', 'sitereins' ), __( 'Open Approvals, decide, then tell the AI to check the request again. Requests expire after 7 days.', 'sitereins' ) );
		self::answer( __( 'I do not trust an agent any more.', 'sitereins' ), __( 'Click Revoke on the Agents tab. Its key stops working at once. To stop all agents, switch off the MCP server in Settings.', 'sitereins' ) );
		echo '</div></div>';
	}

	/**
	 * One step of the flow.
	 *
	 * @param string $title Title.
	 * @param string $text  Text.
	 */
	private static function step( $title, $text ) {
		echo '<li><strong>' . esc_html( $title ) . '</strong><span>' . esc_html( $text ) . '</span></li>';
	}

	/**
	 * A question with its answer.
	 *
	 * @param string $question Question.
	 * @param string $answer   Answer.
	 */
	private static function answer( $question, $answer ) {
		echo '<details class="sitereins-faq"><summary>' . esc_html( $question ) . '</summary><p>' . esc_html( $answer ) . '</p></details>';
	}

	/**
	 * A link to a SiteReins screen.
	 *
	 * @param string $page Page slug with extra query.
	 * @param string $text Link text.
	 * @return string
	 */
	private static function link( $page, $text ) {
		return '<a href="' . esc_url( admin_url( 'admin.php?page=' . $page ) ) . '">' . esc_html( $text ) . '</a>';
	}
}
