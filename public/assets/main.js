// Global variables for configuration
var currentLink;
var currentImg;
var nextImg;
var pauseIcon;
var photos;
var totalPhotos;
var duration;
var isPaused = false;
var timeoutId = null;
var screenWidth;
var screenHeight;
var currentIndex = 0;
var isTransitioning = false;
var transitionMs = 1000;
var showInfo = false;
var infoCache = {};
var activeStart = null;
var activeEnd = null;
var sleeping = false;
var stopped = false;
var imageFailureCount = 0;
var transitionTimeoutId = null;
var showClock = false;
var clockIntervalId = null;
var hiddenIds = {};
var armedAssetId = null;
var armedTimeoutId = null;
var controls = null;
var controlsTimeoutId = null;

/**
 * Initializes the slideshow
 */
function initSlideshow(config) {
    // Get DOM references
    currentLink = document.getElementById('current-link');
    currentImg = document.getElementById('current-img');
    nextImg = document.getElementById('next-img');
    pauseIcon = document.getElementById('pause-icon');
    
    // Configuration
    photos = config.photos;
    totalPhotos = photos.length;
    duration = config.duration * 1000;
    if (config.transition) transitionMs = config.transition * 1000;
    showInfo = !!config.showInfo;
    showClock = !!config.showClock;
    if (typeof config.activeStart === 'number' && typeof config.activeEnd === 'number') {
        activeStart = config.activeStart;
        activeEnd = config.activeEnd;
    }
    
    // Initial dimensions
    updateScreenDimensions();

    // Outside the active hours: black screen, load nothing until they start
    if (activeStart !== null) {
        setInterval(checkSchedule, 30000);
        if (!isWithinActiveHours()) {
            goToSleep();
            return;
        }
    }
    
    // Initialize slideshow if there are photos
    if (totalPhotos > 0) {
        currentImg.addEventListener('error', handleImageError);
        currentImg.addEventListener('load', handleImageLoad);
        nextImg.addEventListener('error', handleImageError);
        nextImg.addEventListener('load', handleImageLoad);

        // Show first image
        loadImage(currentImg, photos[0].id);
        currentImg.className = 'active';
        showPhotoInfo(photos[0].id);

        // Preload second image if available
        if (totalPhotos > 1) {
            loadImage(nextImg, photos[1].id);
            loadPhotoInfo(photos[1].id);
        }

        // Add click handler for pause/play and the on-screen buttons
        currentLink.addEventListener('click', handleTap);
        initControls();

        // Start slideshow
        scheduleNextTransition();
    }
}

/**
 * Starts loading an asset into an image element and tracks its state.
 */
function loadImage(img, assetId) {
    img._assetId = assetId;
    img._loaded = false;
    img._failed = false;
    img.src = buildProxyUrl(assetId);
}

function handleImageLoad() {
    this._loaded = true;
    this._failed = false;
    if (!stopped) {
        imageFailureCount = 0;
    }
}

function handleImageError() {
    if (this._failed) return;
    this._failed = true;
    this._loaded = false;
    if (this === currentImg) {
        skipFailedPhoto();
    }
}

/**
 * Clears pending slide and transition timers.
 */
function clearScheduledTimers() {
    if (typeof timeoutId !== 'undefined' && timeoutId) {
        clearTimeout(timeoutId);
        timeoutId = null;
    }
    if (transitionTimeoutId) {
        clearTimeout(transitionTimeoutId);
        transitionTimeoutId = null;
    }
}

/**
 * Skips a photo whose image failed to load without waiting for the slide timer.
 */
function skipFailedPhoto() {
    if (stopped || sleeping || totalPhotos === 0) return;
    imageFailureCount++;
    clearScheduledTimers();
    isTransitioning = false;

    if (imageFailureCount >= totalPhotos || totalPhotos === 1) {
        stopped = true;
        currentImg.className = 'active';
        currentImg._assetId = null;
        currentImg._loaded = false;
        currentImg._failed = true;
        currentImg.src = '/assets/apple-icon-180.png';
        return;
    }

    currentIndex = (currentIndex + 1) % totalPhotos;
    showSkippedPhoto();
}

function showSkippedPhoto() {
    var targetId = photos[currentIndex].id;
    if (nextImg._assetId !== targetId || nextImg._failed) {
        loadImage(nextImg, targetId);
    }
    currentImg.className = '';
    nextImg.className = 'active';
    showPhotoInfo(targetId);

    var temp = currentImg;
    currentImg = nextImg;
    nextImg = temp;
    if (currentImg._loaded) {
        imageFailureCount = 0;
    }
    nextImg._assetId = null;
    nextImg._loaded = false;
    nextImg._failed = false;
    nextImg.removeAttribute('src');

    isTransitioning = true;
    transitionTimeoutId = setTimeout(function () {
        transitionTimeoutId = null;
        var nextIndex = (currentIndex + 1) % totalPhotos;
        loadImage(nextImg, photos[nextIndex].id);
        loadPhotoInfo(photos[nextIndex].id);
        isTransitioning = false;
        scheduleNextTransition();
    }, transitionMs);
}

/**
 * Updates screen dimensions
 */
function updateScreenDimensions() {
    screenWidth = window.innerWidth || document.documentElement.clientWidth || document.body.clientWidth;
    screenHeight = window.innerHeight || document.documentElement.clientHeight || document.body.clientHeight;
}

/**
 * Builds proxy URL with necessary parameters
 */
function buildProxyUrl(assetId) {
    return '/proxy.php?asset=' + encodeURIComponent(assetId) + 
           '&width=' + encodeURIComponent(screenWidth) +
           '&height=' + encodeURIComponent(screenHeight);
}

/**
 * Loads the next image in the slideshow
 */
function previousImage() {
    if (stopped || sleeping) return;
    if (totalPhotos === 0 || isTransitioning) return;
    clearScheduledTimers();

    isTransitioning = true;

    // Adding totalPhotos ensures the result is always positive
    currentIndex = (currentIndex - 1 + totalPhotos) % totalPhotos;

    // Unlike nextImage, we need the "new" (previous) image ready NOW
    loadImage(nextImg, photos[currentIndex].id);

    currentImg.className = '';
    nextImg.className = 'active';
    showPhotoInfo(photos[currentIndex].id);

    var temp = currentImg;
    currentImg = nextImg;
    nextImg = temp;
    if (currentImg._loaded) {
        imageFailureCount = 0;
    }

    transitionTimeoutId = setTimeout(function () {
        transitionTimeoutId = null;
        var nextIndex = (currentIndex + 1) % totalPhotos;
        loadImage(nextImg, photos[nextIndex].id);
        loadPhotoInfo(photos[nextIndex].id);
        isTransitioning = false;

        // Resume the timer so it doesn't get stuck forever
        scheduleNextTransition();
    }, transitionMs);
}

/**
 * Loads the next image in the slideshow
 */
function nextImage() {
    if (stopped || sleeping) return;
    if (totalPhotos === 0 || isTransitioning) return;

    clearScheduledTimers();
    isTransitioning = true;

    // Move to next index
    currentIndex = (currentIndex + 1) % totalPhotos;

    if (nextImg._failed) {
        // The preloaded photo failed before reaching the screen; skip it too.
        skipFailedPhoto();
        return;
    }

    // Reload the photo manifest at the end of a cycle without reloading the page
    if (currentIndex === 0) {
        refreshManifest();
        return;
    }

    // Defensive: make sure the preloaded element holds the expected photo
    if (nextImg._assetId !== photos[currentIndex].id) {
        loadImage(nextImg, photos[currentIndex].id);
    }

    // Swap images
    currentImg.className = '';
    nextImg.className = 'active';
    showPhotoInfo(photos[currentIndex].id);

    // Update references
    var temp = currentImg;
    currentImg = nextImg;
    nextImg = temp;
    if (currentImg._loaded) {
        imageFailureCount = 0;
    }

    // Preload next image after transition
    transitionTimeoutId = setTimeout(function () {
        transitionTimeoutId = null;
        var nextIndex = (currentIndex + 1) % totalPhotos;
        loadImage(nextImg, photos[nextIndex].id);
        loadPhotoInfo(photos[nextIndex].id);
        isTransitioning = false;
    }, transitionMs);

    // Schedule next transition
    scheduleNextTransition();
}

/**
 * Fetches an updated photo manifest and starts the new cycle without a reload.
 */
function refreshManifest() {
    if (stopped || sleeping) return;

    var xhr = new XMLHttpRequest();
    xhr.open('GET', 'manifest.php' + window.location.search, true);
    xhr.onreadystatechange = function () {
        if (xhr.readyState !== 4) return;
        if (stopped || sleeping) return;
        if (xhr.status !== 200) {
            window.location.reload();
            return;
        }
        var data = null;
        try {
            data = JSON.parse(xhr.responseText);
        } catch (err) {
            data = null;
        }
        if (!data || !data.photos || !data.photos.length) {
            window.location.reload();
            return;
        }
        applyManifest(data);
    };
    xhr.send(null);
}

function applyManifest(data) {
    if (stopped || sleeping) return;

    // A photo hidden while this manifest was on its way may still be listed
    var visible = [];
    for (var i = 0; i < data.photos.length; i++) {
        if (!hiddenIds[data.photos[i].id]) visible.push(data.photos[i]);
    }
    if (!visible.length) {
        window.location.reload();
        return;
    }
    photos = visible;
    totalPhotos = photos.length;
    infoCache = {};
    currentIndex = 0;
    clearScheduledTimers();

    var firstId = photos[0].id;
    if (nextImg._assetId !== firstId || nextImg._failed) {
        loadImage(nextImg, firstId);
    }
    currentImg.className = '';
    nextImg.className = 'active';
    showPhotoInfo(firstId);

    var temp = currentImg;
    currentImg = nextImg;
    nextImg = temp;
    if (currentImg._failed) {
        skipFailedPhoto();
        return;
    }
    if (currentImg._loaded) {
        imageFailureCount = 0;
    }

    isTransitioning = true;
    transitionTimeoutId = setTimeout(function () {
        transitionTimeoutId = null;
        var nextIndex = (currentIndex + 1) % totalPhotos;
        loadImage(nextImg, photos[nextIndex].id);
        loadPhotoInfo(photos[nextIndex].id);
        isTransitioning = false;
        scheduleNextTransition();
    }, transitionMs);
}

/**
 * Fetches date/albums of a photo (cached), then calls back
 */
function loadPhotoInfo(assetId, callback) {
    if (!showInfo) return;
    if (infoCache[assetId]) {
        if (callback) callback(infoCache[assetId]);
        return;
    }
    var xhr = new XMLHttpRequest();
    xhr.open('GET', '/info.php?asset=' + encodeURIComponent(assetId), true);
    xhr.onreadystatechange = function () {
        if (xhr.readyState !== 4) return;
        var data = null;
        if (xhr.status === 200) {
            try { data = JSON.parse(xhr.responseText); } catch (err) { data = null; }
        }
        if (data) infoCache[assetId] = data;
        if (callback) callback(data);
    };
    xhr.send(null);
}

/**
 * Fades the overlay out, swaps its text and fades it back in
 */
function showPhotoInfo(assetId) {
    if (!showInfo) return;
    var box = document.getElementById('photo-info');
    if (!box) return;
    box.className = 'photo-info';
    loadPhotoInfo(assetId, function (data) {
        // Ignore late answers for a photo that is no longer on screen
        if (photos[currentIndex].id !== assetId) return;
        if (!data || (!data.date && !(data.albums && data.albums.length))) return;
        document.getElementById('photo-date').innerHTML = escapeHtml(data.date || '');
        document.getElementById('photo-albums').innerHTML = escapeHtml((data.albums || []).join(' \u00b7 '));
        setTimeout(function () { box.className = 'photo-info visible'; }, transitionMs / 2);
    });
}

function escapeHtml(text) {
    return String(text).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
}

/**
 * True when the device clock is inside the configured active hours
 */
function isWithinActiveHours() {
    if (activeStart === null) return true;
    var now = new Date();
    var minutes = now.getHours() * 60 + now.getMinutes();
    if (activeStart < activeEnd) {
        return minutes >= activeStart && minutes < activeEnd;
    }
    // Range crosses midnight, e.g. 18:00-02:00
    return minutes >= activeStart || minutes < activeEnd;
}

/**
 * Called every 30s when ACTIVE_HOURS is set
 */
function checkSchedule() {
    var active = isWithinActiveHours();
    if (!active && !sleeping) {
        goToSleep();
    } else if (active && sleeping) {
        // Reload to start fresh and pick up photos added overnight
        window.location.reload();
    }
}

function pad2(value) {
    return value < 10 ? '0' + value : String(value);
}

function updateClock() {
    var timeEl = document.getElementById('sleep-time');
    var dateEl = document.getElementById('sleep-date');
    if (!timeEl || !dateEl) return;
    var now = new Date();
    timeEl.textContent = pad2(now.getHours()) + ':' + pad2(now.getMinutes()) + ':' + pad2(now.getSeconds());
    dateEl.textContent = pad2(now.getDate()) + '/' + pad2(now.getMonth() + 1) + '/' + now.getFullYear();
}

function startClock() {
    if (!showClock || clockIntervalId !== null) return;
    updateClock();
    clockIntervalId = setInterval(updateClock, 1000);
}

function goToSleep() {
    sleeping = true;
    clearScheduledTimers();
    document.getElementById('sleep-screen').className = 'sleep-screen visible';
    startClock();
    // Stop showing (and fetching) photos while asleep
    if (currentImg) {
        currentImg.removeAttribute('src');
        currentImg._assetId = null;
        currentImg._loaded = false;
        currentImg._failed = false;
    }
    if (nextImg) {
        nextImg.removeAttribute('src');
        nextImg._assetId = null;
        nextImg._loaded = false;
        nextImg._failed = false;
    }
    var info = document.getElementById('photo-info');
    if (info) info.className = 'photo-info';
}

/**
 * Schedules the next transition
 */
function scheduleNextTransition() {
    if (!isPaused && !sleeping && !stopped) {
        timeoutId = setTimeout(nextImage, duration);
    }
}

/**
 * Toggles pause state
 */
function togglePause(e) {
    // If an event was passed, stop the default action (like scrolling)
    if (e && typeof e.preventDefault === 'function') {
        e.preventDefault();
    }
    isPaused = !isPaused;
    
    if (isPaused) {
        pauseIcon.classList.add('visible');
        if (timeoutId) {
            clearTimeout(timeoutId);
        }
    } else {
        pauseIcon.classList.remove('visible');
        scheduleNextTransition();
    }
}

/**
 * On-screen buttons (SHOW_CONTROLS=true)
 */
function initControls() {
    controls = document.getElementById('controls');
    if (!controls) return;
    // Any use of the buttons keeps them on screen a little longer
    controls.addEventListener('click', showControls);
    document.getElementById('btn-prev').addEventListener('click', function () {
        this.blur();
        if (interruptTransition()) previousImage();
    });
    document.getElementById('btn-next').addEventListener('click', function () {
        this.blur();
        if (interruptTransition()) nextImage();
    });
    document.getElementById('btn-hide').addEventListener('click', function () {
        this.blur();
        hideButtonPressed();
    });
}

/**
 * With on-screen buttons, the first tap only shows them. While they are
 * visible (or when they are disabled) a tap pauses or resumes.
 */
function handleTap(e) {
    if (controls && controls.className !== 'controls visible') {
        if (e && typeof e.preventDefault === 'function') {
            e.preventDefault();
        }
        showControls();
        return;
    }
    togglePause(e);
    if (controls) showControls();
}

function showControls() {
    if (controlsTimeoutId) clearTimeout(controlsTimeoutId);
    controls.className = 'controls visible';
    controlsTimeoutId = setTimeout(function () {
        controlsTimeoutId = null;
        controls.className = 'controls';
    }, 5000);
}

/**
 * Lets a button act during a crossfade instead of being ignored.
 * Returns false while a new manifest is loading: there is nothing to skip to yet.
 */
function interruptTransition() {
    if (isTransitioning && !transitionTimeoutId) return false;
    clearScheduledTimers();
    isTransitioning = false;
    return true;
}

/**
 * The first press asks for confirmation, the second one hides the photo.
 */
function hideButtonPressed() {
    if (stopped || sleeping) return;
    var assetId = currentImg._assetId;
    if (!assetId || hiddenIds[assetId]) return;
    if (armedAssetId === assetId) {
        disarmHideButton();
        hidePhoto(assetId);
        return;
    }
    disarmHideButton();
    armedAssetId = assetId;
    document.getElementById('btn-hide').className = 'armed';
    armedTimeoutId = setTimeout(disarmHideButton, 4000);
}

function disarmHideButton() {
    if (armedTimeoutId) clearTimeout(armedTimeoutId);
    armedTimeoutId = null;
    armedAssetId = null;
    document.getElementById('btn-hide').className = '';
}

function hidePhoto(assetId) {
    var xhr = new XMLHttpRequest();
    xhr.open('POST', '/hide.php', true);
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
    xhr.onreadystatechange = function () {
        if (xhr.readyState !== 4) return;
        if (xhr.status === 200) {
            removePhoto(assetId);
            return;
        }
        // Not saved: keep the photo and flash the button
        var button = document.getElementById('btn-hide');
        button.className = 'failed';
        setTimeout(function () {
            if (button.className === 'failed') button.className = '';
        }, 2000);
    };
    xhr.send('asset=' + encodeURIComponent(assetId));
}

/**
 * Drops a hidden photo from the current cycle and leaves it if it is on screen.
 */
function removePhoto(assetId) {
    hiddenIds[assetId] = true;
    if (stopped || sleeping) return;
    // The manifest on its way replaces the list; applyManifest filters the photo
    if (isTransitioning && !transitionTimeoutId) return;

    var onScreen = currentImg._assetId === assetId;
    for (var i = photos.length - 1; i >= 0; i--) {
        if (photos[i].id !== assetId) continue;
        photos.splice(i, 1);
        if (i <= currentIndex) currentIndex--;
    }
    totalPhotos = photos.length;
    if (totalPhotos === 0) {
        window.location.reload();
        return;
    }
    if (onScreen) {
        interruptTransition();
        nextImage();
    }
}

// Resize event handler
window.addEventListener('resize', updateScreenDimensions);
// This makes the functions visible to index.php
window.nextImage = nextImage;
window.previousImage = previousImage;