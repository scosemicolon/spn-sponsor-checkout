(() => {
  const form = document.querySelector('#campaign-form');
  const status = document.querySelector('#form-status');
  const month = document.querySelector('#campaign-month');
  const transparentLogo = document.querySelector('#transparent-logo-file');
  const fullLogo = document.querySelector('#full-logo-file');
  const video = document.querySelector('#video-file');
  const banners = document.querySelector('#banner-files');
  const extraVideo = document.querySelector('#extra-video-file');
  const extraImage = document.querySelector('#extra-image-file');
  const previewLogo = document.querySelector('#preview-logo');
  const previewOrganization = document.querySelector('#preview-organization');
  const previewMonth = document.querySelector('#preview-month');
  const checkoutButton = document.querySelector('#checkout-button');
  const objectUrls = new Set();

  document.querySelector('#request-id').value = crypto.randomUUID();
  const formatter = new Intl.DateTimeFormat('en-GB', {month:'long',year:'numeric'});
  const now = new Date();
  for (let offset = 0; offset < 12; offset += 1) {
    const date = new Date(now.getFullYear(), now.getMonth() + offset, 1);
    const option = document.createElement('option');
    option.value = `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2,'0')}`;
    option.textContent = formatter.format(date);
    month.append(option);
  }

  async function loadAvailability() {
    try {
      const response = await fetch('/availability.php', {headers:{Accept:'application/json'}});
      if (!response.ok) return;
      const data = await response.json();
      const byMonth = new Map((data.months || []).map(item => [item.value, item]));
      [...month.options].forEach(option => {
        const availability = byMonth.get(option.value);
        if (!availability) return;
        option.disabled = availability.available < 1;
        option.textContent = availability.available < 1
          ? `${availability.label} · fully booked`
          : `${availability.label} · ${availability.available} of ${availability.capacity} available`;
      });
    } catch (_) {
      // Capacity is enforced again atomically by the server during checkout.
    }
  }
  loadAvailability();

  const error = message => { status.classList.remove('is-success'); status.textContent = message; };
  const success = message => { status.classList.add('is-success'); status.textContent = message; };
  const fileSummary = (input, output, empty) => { output.textContent = input.files.length ? `${input.files.length} ${input.files.length === 1 ? 'file' : 'files'} selected` : empty; };
  transparentLogo.addEventListener('change', () => { fileSummary(transparentLogo, document.querySelector('#transparent-logo-count'), 'No file selected'); updatePreview(); });
  fullLogo.addEventListener('change', () => { fileSummary(fullLogo, document.querySelector('#full-logo-count'), 'No file selected'); updatePreview(); });
  video.addEventListener('change', () => fileSummary(video, document.querySelector('#video-count'), 'No file selected'));
  banners.addEventListener('change', () => { if (banners.files.length > 6) { banners.value = ''; error('Choose no more than six banner or wallpaper files.'); } fileSummary(banners, document.querySelector('#banner-count'), 'No files selected'); });
  extraVideo.addEventListener('change', () => fileSummary(extraVideo, document.querySelector('#extra-video-count'), 'No file selected'));
  extraImage.addEventListener('change', () => fileSummary(extraImage, document.querySelector('#extra-image-count'), 'No file selected'));
  document.querySelector('#organization').addEventListener('input', event => { previewOrganization.textContent = event.target.value.trim() || 'Your brand'; });
  month.addEventListener('change', () => { previewMonth.textContent = `${month.selectedOptions[0]?.textContent || 'Choose a campaign month'} · $500`; });

  function updatePreview() {
    const file = transparentLogo.files[0] || fullLogo.files[0];
    if (!file) return;
    objectUrls.forEach(url => URL.revokeObjectURL(url)); objectUrls.clear();
    const url = URL.createObjectURL(file); objectUrls.add(url); previewLogo.src = url;
  }
  const imageDimensions = file => new Promise((resolve,reject) => { const image = new Image(); const url = URL.createObjectURL(file); image.onload = () => { URL.revokeObjectURL(url); resolve({width:image.naturalWidth,height:image.naturalHeight}); }; image.onerror = () => { URL.revokeObjectURL(url); reject(new Error('Image could not be read.')); }; image.src = url; });
  const videoMetadata = file => new Promise((resolve,reject) => { const media = document.createElement('video'); const url = URL.createObjectURL(file); media.preload = 'metadata'; media.onloadedmetadata = () => { URL.revokeObjectURL(url); resolve({width:media.videoWidth,height:media.videoHeight,duration:media.duration}); }; media.onerror = () => { URL.revokeObjectURL(url); reject(new Error('Video could not be read.')); }; media.src = url; });
  const ratioAllowed = (width,height) => [16/9,4/3].some(ratio => Math.abs(width/height-ratio) < .02);

  async function validateCreative() {
    if (!transparentLogo.files[0] && !fullLogo.files[0]) throw new Error('Choose either a transparent logo or a full logo.');
    if (transparentLogo.files[0]) { if (!['image/png','image/gif'].includes(transparentLogo.files[0].type)) throw new Error('The transparent logo must be a PNG or GIF file.'); const dimensions = await imageDimensions(transparentLogo.files[0]); if (dimensions.width < 400 || dimensions.height < 400) throw new Error('The transparent logo must be at least 400 × 400 pixels.'); }
    if (fullLogo.files[0]) { if (!['image/png','image/gif'].includes(fullLogo.files[0].type)) throw new Error('The full logo must be a PNG or GIF file.'); const dimensions = await imageDimensions(fullLogo.files[0]); if (dimensions.width < 400 || dimensions.height < 400) throw new Error('The full logo must be at least 400 × 400 pixels.'); }
    for (const banner of banners.files) if (!['image/png','image/jpeg'].includes(banner.type)) throw new Error('Banners and wallpapers must be PNG or JPG files.');
    if (video.files[0]) { if (!['video/mp4','video/webm'].includes(video.files[0].type)) throw new Error('The video must be an MP4 or WEBM file.'); const metadata = await videoMetadata(video.files[0]); if (metadata.duration < 5 || metadata.duration > 60) throw new Error('The sponsor video must be between 5 and 60 seconds.'); if (metadata.height < 720 || !ratioAllowed(metadata.width,metadata.height)) throw new Error('The video must be at least 720p in either 16:9 or 4:3 format.'); }
    if (extraVideo.files[0]) { if (!['video/mp4','video/webm'].includes(extraVideo.files[0].type)) throw new Error('The extra video must be an MP4 or WEBM file.'); const metadata = await videoMetadata(extraVideo.files[0]); if (metadata.duration < 5 || metadata.duration > 60) throw new Error('The extra video must be between 5 and 60 seconds.'); if (metadata.height < 720 || !ratioAllowed(metadata.width,metadata.height)) throw new Error('The extra video must be at least 720p in either 16:9 or 4:3 format.'); }
    if (extraImage.files[0] && !['image/png','image/jpeg','image/gif'].includes(extraImage.files[0].type)) throw new Error('The extra image must be a PNG, JPG or GIF file.');
  }
  form.addEventListener('submit', async event => {
    event.preventDefault();
    status.textContent = '';
    status.classList.remove('is-success');
    if (!form.reportValidity()) return;
    try {
      await validateCreative();
      checkoutButton.disabled = true;
      checkoutButton.textContent = 'Opening secure checkout…';
      const response = await fetch(form.action, {method:'POST', body:new FormData(form), headers:{Accept:'application/json'}});
      const result = await response.json().catch(() => ({}));
      if (!response.ok || !result.url) throw new Error(result.message || 'Secure checkout could not be opened. Please try again.');
      window.location.assign(result.url);
    } catch (problem) {
      error(problem.message);
      checkoutButton.disabled = false;
      checkoutButton.innerHTML = 'Checkout securely with Stripe <span aria-hidden="true">↗</span>';
      document.querySelector('#request-id').value = crypto.randomUUID();
    }
  });
  window.addEventListener('beforeunload', () => objectUrls.forEach(url => URL.revokeObjectURL(url)));
})();
