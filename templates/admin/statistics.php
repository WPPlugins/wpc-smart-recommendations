<?php
/**
 * Statistics template (Free Version - Premium Upsell).
 *
 * @package Wpcrc
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
?>

<div class="wpcrc-pro-feature-wrap">
	<!-- Premium Notice Banner -->
	<div class="wpcrc-pro-banner">
		<div class="wpcrc-pro-banner-inner">
			<div class="wpcrc-pro-badge">
				<svg viewBox="0 0 24 24" fill="currentColor">
					<path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/>
				</svg>
				<?php esc_html_e( 'Premium Feature', 'wpc-smart-recommendations' ); ?>
			</div>
			<h2 class="wpcrc-pro-banner-title"><?php esc_html_e( 'Statistics & Performance Analytics', 'wpc-smart-recommendations' ); ?></h2>
			<p class="wpcrc-pro-banner-desc">
				<?php
				printf(
					/* translators: %s: Upgrade link */
					esc_html__( 'This feature is only available in the Premium version. Please %s to unlock recommendation performance tracking, CTR metrics, conversion rates, and revenue attribution.', 'wpc-smart-recommendations' ),
					'<a href="' . esc_url( 'https://wpclever.net/downloads/smart-recommendations/' ) . '" target="_blank" rel="noopener noreferrer" class="wpcrc-pro-link-secondary">' . esc_html__( 'upgrade to Premium', 'wpc-smart-recommendations' ) . '</a>'
				);
				?>
			</p>
			<div class="wpcrc-pro-banner-actions">
				<a href="<?php echo esc_url( 'https://wpclever.net/downloads/smart-recommendations/' ); ?>" target="_blank" rel="noopener noreferrer" class="wpcrc-btn-pro">
					<?php esc_html_e( 'Upgrade to Premium', 'wpc-smart-recommendations' ); ?>
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
						<line x1="5" y1="12" x2="19" y2="12"></line>
						<polyline points="12 5 19 12 12 19"></polyline>
					</svg>
				</a>
			</div>
		</div>
	</div>

	<!-- Feature Highlights Grid -->
	<div class="wpcrc-pro-features-grid">
		<div class="wpcrc-pro-feature-item">
			<div class="wpcrc-pro-feature-icon">
				<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
					<line x1="18" y1="20" x2="18" y2="10"></line>
					<line x1="12" y1="20" x2="12" y2="4"></line>
					<line x1="6" y1="20" x2="6" y2="14"></line>
				</svg>
			</div>
			<h3 class="wpcrc-pro-feature-title"><?php esc_html_e( 'Real-time KPI Tracking', 'wpc-smart-recommendations' ); ?></h3>
			<p class="wpcrc-pro-feature-text"><?php esc_html_e( 'Monitor impressions, clicks, add-to-carts, purchases, and total conversion rates across all recommendation widgets.', 'wpc-smart-recommendations' ); ?></p>
		</div>

		<div class="wpcrc-pro-feature-item">
			<div class="wpcrc-pro-feature-icon">
				<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
					<polyline points="23 6 13.5 15.5 8.5 10.5 1 18"></polyline>
					<polyline points="17 6 23 6 23 12"></polyline>
				</svg>
			</div>
			<h3 class="wpcrc-pro-feature-title"><?php esc_html_e( 'CTR & Conversion Rates', 'wpc-smart-recommendations' ); ?></h3>
			<p class="wpcrc-pro-feature-text"><?php esc_html_e( 'Analyze click-through rates (CTR) to evaluate how effectively your recommendations engage store visitors.', 'wpc-smart-recommendations' ); ?></p>
		</div>

		<div class="wpcrc-pro-feature-item">
			<div class="wpcrc-pro-feature-icon">
				<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
					<path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"></path>
				</svg>
			</div>
			<h3 class="wpcrc-pro-feature-title"><?php esc_html_e( 'Revenue Attribution', 'wpc-smart-recommendations' ); ?></h3>
			<p class="wpcrc-pro-feature-text"><?php esc_html_e( 'Measure exact order values and revenue generated directly by customers buying recommended products.', 'wpc-smart-recommendations' ); ?></p>
		</div>

		<div class="wpcrc-pro-feature-item">
			<div class="wpcrc-pro-feature-icon">
				<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
					<circle cx="12" cy="12" r="10"></circle>
					<polyline points="12 6 12 12 14 14"></polyline>
				</svg>
			</div>
			<h3 class="wpcrc-pro-feature-title"><?php esc_html_e( 'Flexible Time Ranges', 'wpc-smart-recommendations' ); ?></h3>
			<p class="wpcrc-pro-feature-text"><?php esc_html_e( 'Inspect performance trends across 7 days, 30 days, or custom date ranges with interactive charts.', 'wpc-smart-recommendations' ); ?></p>
		</div>
	</div>

	<!-- Preview Showcase Card -->
	<div class="wpcrc-pro-preview-card">
		<div class="wpcrc-pro-preview-header">
			<h3 class="wpcrc-pro-preview-title">
				<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
					<rect x="2" y="3" width="20" height="14" rx="2" ry="2"></rect>
					<line x1="8" y1="21" x2="16" y2="21"></line>
					<line x1="12" y1="17" x2="12" y2="21"></line>
				</svg>
				<?php esc_html_e( 'Statistics Dashboard Preview', 'wpc-smart-recommendations' ); ?>
			</h3>
			<span class="wpcrc-pro-preview-tag"><?php esc_html_e( 'Preview', 'wpc-smart-recommendations' ); ?></span>
		</div>

		<div class="wpcrc-pro-preview-body">
			<!-- Mock Controls -->
			<div class="wpcrc-mock-controls">
				<span class="wpcrc-mock-btn active"><?php esc_html_e( '7 Days', 'wpc-smart-recommendations' ); ?></span>
				<span class="wpcrc-mock-btn"><?php esc_html_e( '30 Days', 'wpc-smart-recommendations' ); ?></span>
				<span class="wpcrc-mock-btn"><?php esc_html_e( 'Custom', 'wpc-smart-recommendations' ); ?></span>
			</div>

			<!-- Mock KPI Grid -->
			<div class="wpcrc-mock-kpi-grid">
				<div class="wpcrc-mock-kpi-card">
					<span class="wpcrc-mock-kpi-lbl"><?php esc_html_e( 'Impressions', 'wpc-smart-recommendations' ); ?></span>
					<span class="wpcrc-mock-kpi-val">24,580</span>
				</div>
				<div class="wpcrc-mock-kpi-card">
					<span class="wpcrc-mock-kpi-lbl"><?php esc_html_e( 'Clicks', 'wpc-smart-recommendations' ); ?></span>
					<span class="wpcrc-mock-kpi-val">3,420</span>
				</div>
				<div class="wpcrc-mock-kpi-card">
					<span class="wpcrc-mock-kpi-lbl"><?php esc_html_e( 'CTR', 'wpc-smart-recommendations' ); ?></span>
					<span class="wpcrc-mock-kpi-val">13.9%</span>
				</div>
				<div class="wpcrc-mock-kpi-card">
					<span class="wpcrc-mock-kpi-lbl"><?php esc_html_e( 'Add to Carts', 'wpc-smart-recommendations' ); ?></span>
					<span class="wpcrc-mock-kpi-val">846</span>
				</div>
				<div class="wpcrc-mock-kpi-card">
					<span class="wpcrc-mock-kpi-lbl"><?php esc_html_e( 'Purchases', 'wpc-smart-recommendations' ); ?></span>
					<span class="wpcrc-mock-kpi-val">312</span>
				</div>
				<div class="wpcrc-mock-kpi-card">
					<span class="wpcrc-mock-kpi-lbl"><?php esc_html_e( 'Revenue', 'wpc-smart-recommendations' ); ?></span>
					<span class="wpcrc-mock-kpi-val">$18,450.00</span>
				</div>
			</div>

			<!-- Mock Charts Row -->
			<div class="wpcrc-mock-charts-row">
				<div class="wpcrc-mock-chart-box">
					<div class="wpcrc-mock-chart-title"><?php esc_html_e( 'Recommendation Performance Trends (Last 7 Days)', 'wpc-smart-recommendations' ); ?></div>
					<div class="wpcrc-mock-bars-container">
						<div class="wpcrc-mock-bar-col">
							<div class="wpcrc-mock-bar wpcrc-mock-bar--h35"></div>
							<span class="wpcrc-mock-bar-label">Mon</span>
						</div>
						<div class="wpcrc-mock-bar-col">
							<div class="wpcrc-mock-bar wpcrc-mock-bar--h60"></div>
							<span class="wpcrc-mock-bar-label">Tue</span>
						</div>
						<div class="wpcrc-mock-bar-col">
							<div class="wpcrc-mock-bar wpcrc-mock-bar--h45"></div>
							<span class="wpcrc-mock-bar-label">Wed</span>
						</div>
						<div class="wpcrc-mock-bar-col">
							<div class="wpcrc-mock-bar wpcrc-mock-bar--h80"></div>
							<span class="wpcrc-mock-bar-label">Thu</span>
						</div>
						<div class="wpcrc-mock-bar-col">
							<div class="wpcrc-mock-bar wpcrc-mock-bar--h65"></div>
							<span class="wpcrc-mock-bar-label">Fri</span>
						</div>
						<div class="wpcrc-mock-bar-col">
							<div class="wpcrc-mock-bar wpcrc-mock-bar--h95"></div>
							<span class="wpcrc-mock-bar-label">Sat</span>
						</div>
						<div class="wpcrc-mock-bar-col">
							<div class="wpcrc-mock-bar wpcrc-mock-bar--h75"></div>
							<span class="wpcrc-mock-bar-label">Sun</span>
						</div>
					</div>
				</div>

				<div class="wpcrc-mock-chart-box">
					<div class="wpcrc-mock-chart-title"><?php esc_html_e( 'Algorithm Attribution', 'wpc-smart-recommendations' ); ?></div>
					<div class="wpcrc-mock-donut-preview">
						<div class="wpcrc-mock-donut-ring"></div>
						<div class="wpcrc-mock-donut-legend">
							<span>Co-purchase (48%)</span>
							<span>Co-view (32%)</span>
							<span>Recent (20%)</span>
						</div>
					</div>
				</div>
			</div>
		</div>

		<!-- Locked Overlay -->
		<div class="wpcrc-pro-preview-overlay">
			<div class="wpcrc-pro-overlay-icon">
				<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
					<line x1="18" y1="20" x2="18" y2="10"></line>
					<line x1="12" y1="20" x2="12" y2="4"></line>
					<line x1="6" y1="20" x2="6" y2="14"></line>
				</svg>
			</div>
			<h4 class="wpcrc-pro-overlay-text"><?php esc_html_e( 'Unlock Performance Statistics & Analytics', 'wpc-smart-recommendations' ); ?></h4>
			<p class="wpcrc-pro-overlay-sub"><?php esc_html_e( 'Upgrade to Premium to track impressions, clicks, conversion rates, and attributed revenue from your smart recommendation widgets.', 'wpc-smart-recommendations' ); ?></p>
			<a href="<?php echo esc_url( 'https://wpclever.net/downloads/smart-recommendations/' ); ?>" target="_blank" rel="noopener noreferrer" class="wpcrc-btn-pro">
				<?php esc_html_e( 'Get Premium Version', 'wpc-smart-recommendations' ); ?>
				<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
					<line x1="5" y1="12" x2="19" y2="12"></line>
					<polyline points="12 5 19 12 12 19"></polyline>
				</svg>
			</a>
		</div>
	</div>

	<!-- Bottom CTA Card -->
	<div class="wpcrc-pro-footer-cta">
		<h3><?php esc_html_e( 'Make data-driven merchandising decisions', 'wpc-smart-recommendations' ); ?></h3>
		<p><?php esc_html_e( 'Unlock in-depth reporting, CTR analytics, revenue attribution, and priority support with WPC Smart Recommendations Premium.', 'wpc-smart-recommendations' ); ?></p>
		<a href="<?php echo esc_url( 'https://wpclever.net/downloads/smart-recommendations/' ); ?>" target="_blank" rel="noopener noreferrer" class="wpcrc-btn-pro">
			<?php esc_html_e( 'Upgrade to Premium Now', 'wpc-smart-recommendations' ); ?>
			<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
				<line x1="5" y1="12" x2="19" y2="12"></line>
				<polyline points="12 5 19 12 12 19"></polyline>
			</svg>
		</a>
	</div>
</div>
