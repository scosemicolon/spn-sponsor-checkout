(() => {
  const form = document.querySelector('#campaign-form');
  const status = document.querySelector('#form-status');
  const month = document.querySelector('#campaign-month');
  const transparentLogo = document.querySelector('#transparent-logo-file');
  const fullLogo = document.querySelector('#full-logo-file');
  const video = document.querySelector('#video-file');
  const extraVideo = document.querySelector('#extra-video-file');
  const extraImage = document.querySelector('#extra-image-file');
  const previewLogo = document.querySelector('#preview-logo');
  const previewOrganization = document.querySelector('#preview-organization');
  const previewMonth = document.querySelector('#preview-month');
  const packageInputs = [...document.querySelectorAll('input[name="package"]')];
  const selectedPackage = document.querySelector('#selected-package');
  const uploadGrid = document.querySelector('#upload-grid');
  const uploadPrompt = document.querySelector('#upload-prompt');
  const uploadCards = [...document.querySelectorAll('[data-package-upload]')];
  const objectUrls = new Set();

  document.querySelectorAll('.placement-video video').forEach(media => {
    media.muted = true;
    media.play().catch(() => {});
  });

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

  const error = message => { status.classList.remove('is-success'); status.textContent = message; };
  const success = message => { status.classList.add('is-success'); status.textContent = message; };
  const fileSummary = (input, output, empty) => { output.textContent = input.files.length ? `${input.files.length} ${input.files.length === 1 ? 'file' : 'files'} selected` : empty; };
  transparentLogo.addEventListener('change', () => { fileSummary(transparentLogo, document.querySelector('#transparent-logo-count'), 'No file selected'); updatePreview(); });
  fullLogo.addEventListener('change', () => { fileSummary(fullLogo, document.querySelector('#full-logo-count'), 'No file selected'); updatePreview(); });
  video.addEventListener('change', () => fileSummary(video, document.querySelector('#video-count'), 'No file selected'));
  extraVideo.addEventListener('change', () => fileSummary(extraVideo, document.querySelector('#extra-video-count'), 'No file selected'));
  extraImage.addEventListener('change', () => fileSummary(extraImage, document.querySelector('#extra-image-count'), 'No file selected'));
  document.querySelector('#organization').addEventListener('input', event => { previewOrganization.textContent = event.target.value.trim() || 'Your brand'; });
  const packageDetails = {
    advertisement: { label: 'Advertisement package', price: '$300/month' },
    logo: { label: 'Logo package', price: '$200/month' }
  };
  const chosenPackage = () => packageInputs.find(input => input.checked)?.value || '';
  const updateSelection = () => {
    const value = chosenPackage();
    const details = packageDetails[value];
    const monthLabel = month.value ? month.selectedOptions[0].textContent : 'Choose a campaign month';
    selectedPackage.textContent = details ? `${details.label} · ${details.price}` : 'Choose a package';
    previewMonth.textContent = details ? `${monthLabel} · ${details.price} · maximum six placements` : 'Choose a package and campaign month · maximum six placements';
    uploadGrid.hidden = !details;
    uploadPrompt.hidden = Boolean(details);
    uploadCards.forEach(card => {
      const isActive = card.dataset.packageUpload === value;
      card.hidden = !isActive;
      const input = card.querySelector('input');
      input.disabled = !isActive;
      if (!isActive) {
        input.value = '';
        card.querySelector('output').textContent = 'No file selected';
      }
    });
    video.required = value === 'advertisement';
  };
  packageInputs.forEach(input => input.addEventListener('change', updateSelection));
  month.addEventListener('change', updateSelection);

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
    const packageName = chosenPackage();
    if (packageName === 'logo' && !transparentLogo.files[0] && !fullLogo.files[0]) throw new Error('The logo package requires either a transparent logo or a full logo.');
    if (packageName === 'advertisement' && !video.files[0]) throw new Error('The advertisement package requires a video advertisement.');
    if (transparentLogo.files[0]) { if (!['image/png','image/gif'].includes(transparentLogo.files[0].type)) throw new Error('The transparent logo must be a PNG or GIF file.'); const dimensions = await imageDimensions(transparentLogo.files[0]); if (dimensions.width < 400 || dimensions.height < 400) throw new Error('The transparent logo must be at least 400 × 400 pixels.'); }
    if (fullLogo.files[0]) { if (!['image/png','image/gif'].includes(fullLogo.files[0].type)) throw new Error('The full logo must be a PNG or GIF file.'); const dimensions = await imageDimensions(fullLogo.files[0]); if (dimensions.width < 400 || dimensions.height < 400) throw new Error('The full logo must be at least 400 × 400 pixels.'); }
    if (video.files[0]) { if (!['video/mp4','video/webm'].includes(video.files[0].type)) throw new Error('The video must be an MP4 or WEBM file.'); const metadata = await videoMetadata(video.files[0]); if (metadata.duration < 5 || metadata.duration > 60) throw new Error('The sponsor video must be between 5 and 60 seconds.'); if (metadata.height < 720 || !ratioAllowed(metadata.width,metadata.height)) throw new Error('The video must be at least 720p in either 16:9 or 4:3 format.'); }
    if (extraVideo.files[0]) { if (!['video/mp4','video/webm'].includes(extraVideo.files[0].type)) throw new Error('The extra video must be an MP4 or WEBM file.'); const metadata = await videoMetadata(extraVideo.files[0]); if (metadata.duration < 5 || metadata.duration > 60) throw new Error('The extra video must be between 5 and 60 seconds.'); if (metadata.height < 720 || !ratioAllowed(metadata.width,metadata.height)) throw new Error('The extra video must be at least 720p in either 16:9 or 4:3 format.'); }
    if (extraImage.files[0] && !['image/png','image/jpeg','image/gif'].includes(extraImage.files[0].type)) throw new Error('The extra image must be a PNG, JPG or GIF file.');
  }
  form.addEventListener('submit', async event => { event.preventDefault(); status.textContent = ''; status.classList.remove('is-success'); if (!form.reportValidity()) return; try { await validateCreative(); success('Campaign details are ready for review. No files or contact details were uploaded from this preview.'); document.querySelector('.steps li:nth-child(2)').classList.add('is-active'); } catch (problem) { error(problem.message); } });
  window.addEventListener('beforeunload', () => objectUrls.forEach(url => URL.revokeObjectURL(url)));
})();
