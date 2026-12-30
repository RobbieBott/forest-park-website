</main>
<footer class="foot">
	<div class="wrap">
		<div class="foot-cols">
			<div><strong>Quick Links</strong><?php echo fp_menu('foot1'); ?></div>
			<div><strong>Ministries</strong><?php echo fp_menu('foot2'); ?></div>
			<div><strong>Next Steps</strong><?php echo fp_menu('foot3'); ?></div>
			<div>
				<strong>Location</strong><p><a href="https://www.google.com/maps/search/?api=1&amp;query=<?php echo rawurlencode('Forest Park Church of Christ, ' . preg_replace('/,?\s*\R\s*/', ', ', fp_info('address'))); ?>"><?php echo nl2br(esc_html(fp_info('address'))); ?></a></p>
				<strong>Phone</strong><p><a href="tel:+1<?php echo esc_attr(preg_replace('/\D/', '', fp_info('phone'))); ?>"><?php echo esc_html(fp_info('phone')); ?></a></p>
				<strong>Service Times</strong><p><?php echo nl2br(esc_html(fp_info('services'))); ?></p>
			</div>
		</div>
		<div class="foot-end">
			<div>
				<?php echo fp_logo(); ?>
				<p class="foot-small"><a href="<?php echo esc_url(home_url('/privacy/')); ?>">Privacy Policy</a> <a href="<?php echo esc_url(home_url('/terms/')); ?>">Terms of Use</a></p>
			</div>
			<div class="social">
				<?php if ($fb = fp_info('facebook')) : ?><a href="<?php echo esc_url($fb); ?>" aria-label="Forest Park on Facebook"><svg width="13" height="22" viewBox="0 0 13 22" aria-hidden="true"><path fill="#fff" d="M12 12.300l.6-3.900H8.800V5.900c0-1.100.5-2.100 2.200-2.100h1.700V.5S11.200.2 9.700.2C6.600.2 4.600 2.100 4.600 5.400v3H1.100v3.900h3.500V22h4.200v-9.700z"/></svg></a><?php endif; ?>
				<?php if ($yt = fp_info('youtube')) : ?><a href="<?php echo esc_url($yt); ?>" aria-label="Forest Park on YouTube"><svg width="26" height="19" viewBox="0 0 26 19" aria-hidden="true"><rect width="26" height="19" rx="5" fill="#fff"/><path d="M10.500 5.300v8.400l7-4.200z" fill="#222"/></svg></a><?php endif; ?>
			</div>
		</div>
	</div>
</footer>
<?php wp_footer(); ?>
</body>
</html>
