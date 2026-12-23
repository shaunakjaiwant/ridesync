// RideSync map picker and route preview.
(function () {
    var FARE_RATE_PER_KM = 25.6;

    function ready(callback) {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', callback);
        } else {
            callback();
        }
    }

    ready(function () {
        initRideMapPickers();
        initRideDetailMaps();
    });

    function initRideMapPickers() {
        document.querySelectorAll('[data-map-picker]').forEach(function (picker) {
            if (picker.dataset.mapPickerInitialized === 'true') return;
            picker.dataset.mapPickerInitialized = 'true';

            var canvas = picker.querySelector('[data-map-canvas]');
            var originInput = document.getElementById('origin');
            var destinationInput = document.getElementById('destination');

            function bindTextOnlySuggestions() {
                initLocationSuggestions('origin', originInput, null, null);
                initLocationSuggestions('destination', destinationInput, null, null);
            }

            if (!canvas) {
                bindTextOnlySuggestions();
                setStatus(picker, 'Map container is unavailable. You can still type locations manually.');
                return;
            }

            if (!window.L) {
                bindTextOnlySuggestions();
                markMapUnavailable(canvas, 'Map tools are temporarily unavailable. You can still type locations manually.');
                picker.querySelectorAll('[data-map-mode], [data-map-search-origin], [data-map-search-destination], [data-map-swap], [data-map-clear]').forEach(function (button) {
                    button.disabled = true;
                });
                setStatus(picker, 'Map could not load. You can still type locations manually.');
                return;
            }

            var originLat = picker.querySelector('[data-origin-lat]');
            var originLng = picker.querySelector('[data-origin-lng]');
            var destinationLat = picker.querySelector('[data-destination-lat]');
            var destinationLng = picker.querySelector('[data-destination-lng]');
            var routeDistanceInput = picker.querySelector('[data-route-distance-input]');
            var routePolylineInput = picker.querySelector('[data-route-polyline-input]');
            var routeDistanceLabel = picker.querySelector('[data-route-distance]');
            var routeFareLabel = picker.querySelector('[data-route-fare]');
            var activeMode = 'origin';
            var markers = {};
            var routeLayer = null;

            var map = L.map(canvas, {
                zoomControl: true,
                scrollWheelZoom: true
            }).setView([12.9141, 74.8560], 11);

            addTiles(map);
            bindMapResize(canvas, map);

            picker.querySelectorAll('[data-map-mode]').forEach(function (button) {
                button.addEventListener('click', function () {
                    activeMode = button.dataset.mapMode;
                    setActiveMode(picker, activeMode);
                    setStatus(picker, activeMode === 'origin' ? 'Click the map to set departure.' : 'Click the map to set destination.');
                });
            });

            map.on('click', function (event) {
                setPoint(activeMode, event.latlng, true);
                activeMode = activeMode === 'origin' ? 'destination' : 'origin';
                setActiveMode(picker, activeMode);
            });

            var container = picker.closest('form') || picker.closest('.form-container') || picker.parentElement || document;
            var currentButtons = container.querySelectorAll('[data-use-current-location], [data-use-current-location-departure]');
            currentButtons.forEach(function (currentButton) {
                currentButton.dataset.mapManagedLocation = 'true';
                currentButton.addEventListener('click', function (e) {
                    e.preventDefault();
                    if (!navigator.geolocation) {
                        setStatus(picker, 'Your browser does not support location detection. Please type your location manually.');
                        return;
                    }

                    setStatus(picker, 'Detecting your current location...');
                    currentButton.disabled = true;
                    var originalHtml = currentButton.innerHTML;
                    currentButton.innerHTML = 'Locating...';

                    function restoreCurrentButton() {
                        currentButton.disabled = false;
                        currentButton.innerHTML = originalHtml;
                    }

                    function handleLocationSuccess(position) {
                        restoreCurrentButton();
                        var latlng = L.latLng(position.coords.latitude, position.coords.longitude);
                        setPoint('origin', latlng, true);
                        map.setView(latlng, 15);
                        activeMode = 'destination';
                        setActiveMode(picker, activeMode);
                        setStatus(picker, 'Departure set to your location! Now choose destination.');
                    }

                    function handleLocationError(err) {
                        restoreCurrentButton();
                        var errMsg = 'Unable to access your location.';
                        if (err && err.code === 1) {
                            errMsg = 'Location permission was denied. Allow access in browser settings or type your location.';
                        } else if (err && err.code === 2) {
                            errMsg = 'Location unavailable. Check that GPS/network location is enabled.';
                        } else if (err && err.code === 3) {
                            errMsg = 'Location request timed out. Please try again or type your location.';
                        }
                        setStatus(picker, errMsg);
                    }

                    // Multi-tier geolocation: Fast high-accuracy (4s) -> fallback to network/low-accuracy (8s)
                    navigator.geolocation.getCurrentPosition(
                        handleLocationSuccess,
                        function (err) {
                            if (err && (err.code === 2 || err.code === 3)) {
                                setStatus(picker, 'Resolving via network location...');
                                navigator.geolocation.getCurrentPosition(
                                    handleLocationSuccess,
                                    handleLocationError,
                                    { enableHighAccuracy: false, timeout: 8000, maximumAge: 300000 }
                                );
                            } else {
                                handleLocationError(err);
                            }
                        },
                        { enableHighAccuracy: true, timeout: 4000, maximumAge: 30000 }
                    );
                });
            });

            var originSearch = picker.querySelector('[data-map-search-origin]');
            if (originSearch) {
                originSearch.addEventListener('click', function () {
                    geocodeInput('origin', originInput, map, setPoint, picker);
                });
            }

            var destinationSearch = picker.querySelector('[data-map-search-destination]');
            if (destinationSearch) {
                destinationSearch.addEventListener('click', function () {
                    geocodeInput('destination', destinationInput, map, setPoint, picker);
                });
            }

            var clearButton = picker.querySelector('[data-map-clear]');
            if (clearButton) {
                clearButton.addEventListener('click', function () {
                    Object.keys(markers).forEach(function (key) {
                        map.removeLayer(markers[key]);
                    });
                    markers = {};
                    if (routeLayer) map.removeLayer(routeLayer);
                    routeLayer = null;
                    originLat.value = '';
                    originLng.value = '';
                    destinationLat.value = '';
                    destinationLng.value = '';
                    routeDistanceInput.value = '';
                    if (routePolylineInput) routePolylineInput.value = '';
                    routeDistanceLabel.textContent = 'Distance not set';
                    if (routeFareLabel) routeFareLabel.textContent = 'Fare estimate appears here';
                    activeMode = 'origin';
                    setActiveMode(picker, activeMode);
                    updatePinReadinessBadges();
                    setStatus(picker, 'Choose departure, then destination.');
                });
            }

            var swapButton = picker.querySelector('[data-map-swap]');
            if (swapButton) {
                swapButton.addEventListener('click', function () {
                    var originText = originInput ? originInput.value : '';
                    var destinationText = destinationInput ? destinationInput.value : '';
                    var originPoint = markers.origin ? markers.origin.getLatLng() : null;
                    var destinationPoint = markers.destination ? markers.destination.getLatLng() : null;

                    if (originInput) originInput.value = destinationText;
                    if (destinationInput) destinationInput.value = originText;

                    if (originPoint && destinationPoint) {
                        markers.origin.setLatLng(destinationPoint);
                        markers.destination.setLatLng(originPoint);
                        updateHidden('origin', destinationPoint);
                        updateHidden('destination', originPoint);
                        updateRoute();
                        setStatus(picker, 'Route swapped. You can drag either pin to adjust.');
                    } else if (originPoint || destinationPoint) {
                        var existingType = originPoint ? 'origin' : 'destination';
                        var targetType = existingType === 'origin' ? 'destination' : 'origin';
                        var movedPoint = originPoint || destinationPoint;

                        map.removeLayer(markers[existingType]);
                        delete markers[existingType];
                        clearHiddenPoint(existingType);
                        setPoint(targetType, movedPoint, false);
                        if (routeLayer) map.removeLayer(routeLayer);
                        routeLayer = null;
                        if (routeDistanceInput) routeDistanceInput.value = '';
                        if (routePolylineInput) routePolylineInput.value = '';
                        if (routeDistanceLabel) routeDistanceLabel.textContent = 'Distance not set';
                        if (routeFareLabel) routeFareLabel.textContent = 'Fare estimate appears here';
                        setStatus(picker, 'Locations swapped. Set the other pin to calculate distance.');
                    } else {
                        var originLatValue = originLat.value;
                        var originLngValue = originLng.value;
                        originLat.value = destinationLat.value;
                        originLng.value = destinationLng.value;
                        destinationLat.value = originLatValue;
                        destinationLng.value = originLngValue;
                        if (routeLayer) map.removeLayer(routeLayer);
                        routeLayer = null;
                        if (routeDistanceInput) routeDistanceInput.value = '';
                        if (routePolylineInput) routePolylineInput.value = '';
                        if (routeDistanceLabel) routeDistanceLabel.textContent = 'Distance not set';
                        if (routeFareLabel) routeFareLabel.textContent = 'Fare estimate appears here';
                        updatePinReadinessBadges();
                        setStatus(picker, 'Locations swapped. Set both pins to calculate distance.');
                    }

                    activeMode = 'origin';
                    setActiveMode(picker, activeMode);
                });
            }

            function clearHiddenPoint(type) {
                if (type === 'origin') {
                    if (originLat) originLat.value = '';
                    if (originLng) originLng.value = '';
                } else {
                    if (destinationLat) destinationLat.value = '';
                    if (destinationLng) destinationLng.value = '';
                }
                if (routeLayer) {
                    map.removeLayer(routeLayer);
                    routeLayer = null;
                }
                if (routeDistanceInput) routeDistanceInput.value = '';
                if (routePolylineInput) routePolylineInput.value = '';
                if (routeDistanceLabel) routeDistanceLabel.textContent = 'Distance not set';
                if (routeFareLabel) routeFareLabel.textContent = 'Fare estimate appears here';
                updatePinReadinessBadges();
            }

            function handleManualInputEdit(type) {
                if (markers[type]) {
                    map.removeLayer(markers[type]);
                    delete markers[type];
                }
                clearHiddenPoint(type);
                setStatus(picker, 'Select a suggestion or click the map to pin this ' + (type === 'origin' ? 'departure.' : 'destination.'));
            }

            initLocationSuggestions('origin', originInput, function (selected) {
                if (!suggestionHasCoordinates(selected)) {
                    setStatus(picker, 'Resolving map pin for ' + (selected.short_name || selected.display_name) + '...');
                    geocodeInput('origin', originInput, map, setPoint, picker);
                    return;
                }

                var latlng = L.latLng(parseFloat(selected.lat), parseFloat(selected.lon));
                setPoint('origin', latlng, false);
                map.setView(latlng, 14);
                activeMode = 'destination';
                setActiveMode(picker, activeMode);
            }, function () {
                handleManualInputEdit('origin');
            });

            initLocationSuggestions('destination', destinationInput, function (selected) {
                if (!suggestionHasCoordinates(selected)) {
                    setStatus(picker, 'Resolving map pin for ' + (selected.short_name || selected.display_name) + '...');
                    geocodeInput('destination', destinationInput, map, setPoint, picker);
                    return;
                }

                var latlng = L.latLng(parseFloat(selected.lat), parseFloat(selected.lon));
                setPoint('destination', latlng, false);
                map.setView(latlng, 14);
                activeMode = 'origin';
                setActiveMode(picker, activeMode);
            }, function () {
                handleManualInputEdit('destination');
            });

            restorePointFromHidden('origin', originLat.value, originLng.value);
            restorePointFromHidden('destination', destinationLat.value, destinationLng.value);

            function restorePointFromHidden(type, latValue, lngValue) {
                var lat = parseFloat(latValue);
                var lng = parseFloat(lngValue);
                if (!isFinite(lat) || !isFinite(lng)) return;

                var latlng = L.latLng(lat, lng);
                setPoint(type, latlng, false);
                if (type === 'origin') {
                    map.setView(latlng, 13);
                }
            }

            function setPoint(type, latlng, shouldReverseGeocode) {
                var isOrigin = type === 'origin';
                var icon = makePinIcon(isOrigin ? 'A' : 'D', isOrigin ? 'origin' : 'destination');

                if (!markers[type]) {
                    markers[type] = L.marker(latlng, {
                        draggable: true,
                        icon: icon
                    }).addTo(map);

                    markers[type].on('dragend', function () {
                        var nextLatLng = markers[type].getLatLng();
                        updateHidden(type, nextLatLng);
                        reverseGeocode(type, nextLatLng, isOrigin ? originInput : destinationInput);
                        updateRoute();
                    });
                } else {
                    markers[type].setLatLng(latlng);
                }

                updateHidden(type, latlng);
                if (shouldReverseGeocode) {
                    reverseGeocode(type, latlng, isOrigin ? originInput : destinationInput);
                }
                updateRoute();
            }

            window.ridesyncSetMapOrigin = function (lat, lng, address) {
                if (!map || !window.L) return;
                var latlng = L.latLng(lat, lng);
                setPoint('origin', latlng, false);
                map.setView(latlng, 15);
                activeMode = 'destination';
                setActiveMode(picker, activeMode);
                setStatus(picker, 'Departure set to ' + (address || 'current location') + '! Click map to set destination.');
            };

            function updateHidden(type, latlng) {
                if (type === 'origin') {
                    originLat.value = latlng.lat.toFixed(7);
                    originLng.value = latlng.lng.toFixed(7);
                } else {
                    destinationLat.value = latlng.lat.toFixed(7);
                    destinationLng.value = latlng.lng.toFixed(7);
                }
                updatePinReadinessBadges();
            }

            function updatePinReadinessBadges() {
                var originBadge = picker.querySelector('[data-pin-origin-badge]');
                var destBadge = picker.querySelector('[data-pin-destination-badge]');
                var hasOrigin = !!(originLat && originLat.value);
                var hasDest = !!(destinationLat && destinationLat.value);

                if (originBadge) {
                    originBadge.innerHTML = 'Departure Pin: ' + (hasOrigin ? '<strong style="color: #16a34a;">Set ✓</strong>' : '<strong style="color: #d97706;">Not set</strong>');
                }
                if (destBadge) {
                    destBadge.innerHTML = 'Destination Pin: ' + (hasDest ? '<strong style="color: #16a34a;">Set ✓</strong>' : '<strong style="color: #d97706;">Not set</strong>');
                }
            }

            function updateRoute() {
                if (!markers.origin || !markers.destination) {
                    setStatus(picker, markers.origin ? 'Now set destination.' : 'Choose departure, then destination.');
                    return;
                }

                var start = markers.origin.getLatLng();
                var end = markers.destination.getLatLng();
                if (haversineDistance(start, end) < 0.05) {
                    if (routeLayer) {
                        map.removeLayer(routeLayer);
                        routeLayer = null;
                    }
                    if (routeDistanceInput) routeDistanceInput.value = '';
                    if (routePolylineInput) routePolylineInput.value = '';
                    if (routeDistanceLabel) routeDistanceLabel.textContent = 'Same location';
                    if (routeFareLabel) routeFareLabel.textContent = 'Choose a different destination';
                    setStatus(picker, 'Departure and destination cannot be the same spot.');
                    return;
                }
                setStatus(picker, 'Calculating route distance...');

                fetchRoute(start, end).then(function (route) {
                    if (routeLayer) map.removeLayer(routeLayer);
                    routeLayer = L.polyline(route.latlngs, {
                        color: '#1f9d66',
                        weight: 5,
                        opacity: 0.9,
                        lineCap: 'round'
                    }).addTo(map);
                    map.fitBounds(routeLayer.getBounds(), { padding: [28, 28] });
                    routeDistanceInput.value = route.distanceKm.toFixed(2);
                    if (routePolylineInput) {
                        routePolylineInput.value = compactRouteGeometry(route.latlngs);
                    }
                    routeDistanceLabel.textContent = route.distanceKm.toFixed(2) + ' km route';
                    if (routeFareLabel) {
                        routeFareLabel.textContent = farePreviewLabel(route.distanceKm);
                    }
                    setStatus(picker, 'Route set. You can drag either pin to adjust.');
                });
            }

        });
    }

    function initLocationSuggestions(type, input, onSelect, onManualEdit) {
        if (!input || input.dataset.locationSuggestionsBound === 'true') return;

        input.dataset.locationSuggestionsBound = 'true';
        var parentGroup = input.parentElement;
        if (parentGroup && getComputedStyle(parentGroup).position === 'static') {
            parentGroup.style.position = 'relative';
        }

        var suggestions = document.createElement('div');
        suggestions.className = 'map-location-suggestions';
        input.insertAdjacentElement('afterend', suggestions);
        input.setAttribute('autocomplete', 'off');
        input.setAttribute('aria-autocomplete', 'list');
        suggestions.setAttribute('role', 'listbox');
        suggestions.setAttribute('aria-label', type === 'origin' ? 'Departure suggestions' : 'Destination suggestions');

        var timer = null;
        var requestSequence = 0;
        var activeIndex = -1;
        var currentResults = [];
        var activeController = null;

        function closeDropdown() {
            if (activeController) {
                try { activeController.abort(); } catch (e) {}
                activeController = null;
            }
            suggestions.innerHTML = '';
            suggestions.classList.remove('is-visible');
            activeIndex = -1;
            currentResults = [];
        }

        function setActiveOption(index) {
            var buttons = suggestions.querySelectorAll('button[data-suggestion-index]');
            if (!buttons.length) {
                activeIndex = -1;
                return;
            }
            if (index < 0) index = buttons.length - 1;
            if (index >= buttons.length) index = 0;
            activeIndex = index;

            buttons.forEach(function (btn, idx) {
                var isActive = idx === activeIndex;
                btn.classList.toggle('is-active', isActive);
                btn.setAttribute('aria-selected', isActive ? 'true' : 'false');
                if (isActive && typeof btn.scrollIntoView === 'function') {
                    btn.scrollIntoView({ block: 'nearest' });
                }
            });
        }

        function selectItem(selected) {
            if (!selected) return;
            input.dataset.suppressSuggestions = 'true';
            input.value = selected.short_name || selected.display_name;
            closeDropdown();
            if (typeof onSelect === 'function') {
                onSelect(selected);
            }
        }

        function renderResults(results) {
            currentResults = Array.isArray(results) ? results : [];
            activeIndex = -1;

            if (!currentResults.length) {
                suggestions.innerHTML = '<button type="button" disabled>No matching locations found</button>';
                suggestions.classList.add('is-visible');
                return;
            }

            suggestions.innerHTML = currentResults.map(function (item, index) {
                var title = item.short_name || item.display_name || '';
                var subtitle = item.subtitle || item.display_name || '';
                var showSub = subtitle && subtitle.toLowerCase() !== title.toLowerCase();

                return '<button type="button" role="option" aria-selected="false" data-suggestion-index="' + index + '">'
                    + '<span class="loc-sugg-row">'
                    + '<span class="loc-sugg-text">'
                    + '<span class="loc-sugg-title">' + escapeHtml(title) + '</span>'
                    + (showSub ? '<span class="loc-sugg-sub">' + escapeHtml(subtitle) + '</span>' : '')
                    + '</span>'
                    + '</span>'
                    + '</button>';
            }).join('');

            suggestions.classList.add('is-visible');

            suggestions.querySelectorAll('[data-suggestion-index]').forEach(function (button) {
                button.addEventListener('mousedown', function (event) {
                    event.preventDefault();
                    selectItem(currentResults[parseInt(button.dataset.suggestionIndex, 10)]);
                });
            });
        }

        input.addEventListener('keydown', function (event) {
            if (!suggestions.classList.contains('is-visible')) return;
            if (event.key === 'ArrowDown') {
                event.preventDefault();
                setActiveOption(activeIndex + 1);
            } else if (event.key === 'ArrowUp') {
                event.preventDefault();
                setActiveOption(activeIndex - 1);
            } else if (event.key === 'Enter' && activeIndex >= 0 && currentResults[activeIndex]) {
                event.preventDefault();
                selectItem(currentResults[activeIndex]);
            } else if (event.key === 'Escape') {
                closeDropdown();
            }
        });

        input.addEventListener('input', function () {
            if (input.dataset.suppressSuggestions === 'true') {
                delete input.dataset.suppressSuggestions;
                return;
            }

            if (typeof onManualEdit === 'function') {
                onManualEdit();
            }

            clearTimeout(timer);
            if (activeController) {
                try { activeController.abort(); } catch (e) {}
                activeController = null;
            }
            requestSequence += 1;
            var query = input.value.trim();

            if (query.length < 2) {
                closeDropdown();
                return;
            }

            var requestId = requestSequence;
            timer = setTimeout(function () {
                suggestions.innerHTML = '<button type="button" disabled>Finding real-time locations...</button>';
                suggestions.classList.add('is-visible');

                activeController = typeof AbortController === 'function' ? new AbortController() : null;
                var signal = activeController ? activeController.signal : undefined;

                fetchLocationSuggestions(query, signal).then(function (results) {
                    if (requestId !== requestSequence) return;
                    activeController = null;
                    renderResults(results);
                }).catch(function (err) {
                    if (err && err.name === 'AbortError') return;
                    if (requestId !== requestSequence) return;
                    activeController = null;
                    suggestions.innerHTML = '<button type="button" disabled>Could not load live locations</button>';
                });
            }, 220);
        });

        document.addEventListener('click', function (event) {
            if (event.target !== input && !suggestions.contains(event.target)) {
                closeDropdown();
            }
        });
    }

    function initRideDetailMaps() {
        document.querySelectorAll('[data-ride-map]').forEach(function (canvas) {
            if (!window.L) {
                markMapUnavailable(canvas, 'Route map is temporarily unavailable.');
                return;
            }

            var origin = L.latLng(parseFloat(canvas.dataset.originLat), parseFloat(canvas.dataset.originLng));
            var destination = L.latLng(parseFloat(canvas.dataset.destinationLat), parseFloat(canvas.dataset.destinationLng));

            if (!isFinite(origin.lat) || !isFinite(origin.lng) || !isFinite(destination.lat) || !isFinite(destination.lng)) {
                return;
            }

            var map = L.map(canvas, {
                zoomControl: true,
                scrollWheelZoom: false
            }).setView(origin, 12);

            addTiles(map);
            L.marker(origin, { icon: makePinIcon('A', 'origin') }).addTo(map).bindPopup(canvas.dataset.origin || 'Departure');
            L.marker(destination, { icon: makePinIcon('D', 'destination') }).addTo(map).bindPopup(canvas.dataset.destination || 'Destination');
            bindMapResize(canvas, map);

            fetchRoute(origin, destination).then(function (route) {
                var routeLayer = L.polyline(route.latlngs, {
                    color: '#1f9d66',
                    weight: 5,
                    opacity: 0.9,
                    lineCap: 'round'
                }).addTo(map);
                map.fitBounds(routeLayer.getBounds(), { padding: [28, 28] });
            });
        });
    }

    function bindMapResize(canvas, map) {
        if (!canvas || !map) return;

        var timer = null;
        var refresh = function () {
            clearTimeout(timer);
            timer = setTimeout(function () {
                map.invalidateSize();
            }, 120);
        };

        window.addEventListener('resize', refresh, { passive: true });
        window.addEventListener('orientationchange', refresh, { passive: true });

        if (window.ResizeObserver) {
            var observer = new ResizeObserver(refresh);
            observer.observe(canvas);
        }

        setTimeout(refresh, 150);
    }

    function addTiles(map) {
        var tiles = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; OpenStreetMap'
        });

        tiles.on('tileload', function (event) {
            if (!event.tile) return;
            event.tile.alt = '';
            event.tile.setAttribute('aria-hidden', 'true');
        });

        tiles.addTo(map);
    }

    function makePinIcon(label, type) {
        return L.divIcon({
            className: 'map-pin-icon map-pin-' + type,
            html: '<span>' + label + '</span>',
            iconSize: [34, 34],
            iconAnchor: [17, 17],
            popupAnchor: [0, -18]
        });
    }

    function setActiveMode(picker, activeMode) {
        picker.querySelectorAll('[data-map-mode]').forEach(function (button) {
            button.classList.toggle('is-active', button.dataset.mapMode === activeMode);
        });
    }

    function setStatus(picker, message) {
        var status = picker.querySelector('[data-map-status]');
        if (status) status.textContent = message;
    }

    function markMapUnavailable(canvas, message) {
        if (!canvas) return;

        canvas.classList.add('map-unavailable');
        canvas.textContent = message;
    }

    function geocodeInput(type, input, map, setPoint, picker) {
        var query = input && input.value ? input.value.trim() : '';
        if (query.length < 2) {
            setStatus(picker, 'Type a location first.');
            return;
        }

        setStatus(picker, 'Searching ' + query + '...');
        fetchLocationSuggestions(query)
            .then(function (results) {
                var selected = results.filter(suggestionHasCoordinates)[0] || null;
                if (!selected) {
                    setStatus(picker, 'No location found. Try a more specific place.');
                    return;
                }

                var latlng = L.latLng(parseFloat(selected.lat), parseFloat(selected.lon));
                setPoint(type, latlng, false);
                map.setView(latlng, 14);
                if (input) {
                    input.dataset.suppressSuggestions = 'true';
                    input.value = selected.short_name || selected.display_name;
                }
            })
            .catch(function () {
                setStatus(picker, 'Location search failed. You can click the map instead.');
            });
    }

    function fetchLocationSuggestions(query, signal) {
        return fetch('/ridesync/api/location_suggestions.php?q=' + encodeURIComponent(query), {
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json'
            },
            signal: signal
        })
            .then(function (response) {
                if (!response.ok) throw new Error('Suggestion API failed');
                return response.json();
            })
            .then(function (payload) {
                if (payload && payload.ok && Array.isArray(payload.suggestions)) {
                    return payload.suggestions;
                }
                throw new Error('Suggestion API returned invalid payload');
            })
            .catch(function (err) {
                if (err && err.name === 'AbortError') {
                    throw err;
                }
                // Direct real-time Photon fallback if backend API is unreachable
                return fetch('https://photon.komoot.io/api/?q=' + encodeURIComponent(query) + '&limit=8&lat=12.9141&lon=74.8560&lang=en', {
                    signal: signal
                })
                    .then(function (response) { return response.json(); })
                    .then(function (data) {
                        var features = data && Array.isArray(data.features) ? data.features : [];
                        return features.map(function (feature) {
                            var coords = feature.geometry && feature.geometry.coordinates;
                            var props = feature.properties || {};
                            if (!Array.isArray(coords) || coords.length < 2) return null;
                            if (props.countrycode && String(props.countrycode).toLowerCase() !== 'in') return null;
                            var name = props.name || props.street || props.city || '';
                            var city = props.city || props.town || props.county || '';
                            var parts = [name, props.street, props.district, city, props.state, props.country]
                                .filter(function (p, i, arr) { return p && arr.indexOf(p) === i; });
                            var shortName = [name, city].filter(function (p, i, arr) { return p && arr.indexOf(p) === i; }).join(', ');
                            var displayName = parts.join(', ');
                            return {
                                display_name: displayName,
                                short_name: shortName || displayName,
                                subtitle: displayName,
                                lat: String(coords[1]),
                                lon: String(coords[0]),
                                source: 'live_photon'
                            };
                        }).filter(Boolean);
                    });
            });
    }

    function suggestionHasCoordinates(item) {
        if (!item) return false;

        var lat = parseFloat(item.lat);
        var lon = parseFloat(item.lon);
        return isFinite(lat) && isFinite(lon);
    }

    function formatINR(value) {
        return new Intl.NumberFormat('en-IN', {
            style: 'currency',
            currency: 'INR',
            maximumFractionDigits: 0
        }).format(Math.max(0, Math.round(value)));
    }

    function formatRate(value) {
        return new Intl.NumberFormat('en-IN', {
            style: 'currency',
            currency: 'INR',
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        }).format(Math.max(0, value));
    }

    function ceilRupee(value) {
        return Math.ceil(Number(Number(value).toFixed(6)));
    }

    function normalizeDistanceKm(distanceKm) {
        var numeric = Number(distanceKm);
        if (!isFinite(numeric) || numeric <= 0) {
            numeric = 1;
        }
        return Math.round(Math.max(0.1, Math.min(1000, numeric)) * 100) / 100;
    }

    function farePreviewLabel(distanceKm) {
        var distance = normalizeDistanceKm(distanceKm);
        var fare = Math.max(1, ceilRupee(distance * FARE_RATE_PER_KM));
        return formatINR(fare) + ' ride fare @ ' + formatRate(FARE_RATE_PER_KM) + '/km';
    }

    function compactRouteGeometry(latlngs) {
        if (!Array.isArray(latlngs) || !latlngs.length) return '';

        var maxPoints = 42;
        var step = Math.max(1, Math.ceil(latlngs.length / maxPoints));
        var compact = [];

        latlngs.forEach(function (latlng, index) {
            if (index % step === 0 || index === latlngs.length - 1) {
                compact.push([
                    Number(latlng.lat.toFixed(5)),
                    Number(latlng.lng.toFixed(5))
                ]);
            }
        });

        return JSON.stringify(compact);
    }

    function escapeHtml(value) {
        return String(value || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function reverseGeocode(type, latlng, input) {
        if (input && input.value.trim() === '') {
            input.value = latlng.lat.toFixed(5) + ', ' + latlng.lng.toFixed(5);
        }

        // Query our server-side proxy first (supports campus landmarks and server-side cache)
        fetch('/ridesync/api/reverse_geocode.php?lat=' + encodeURIComponent(latlng.lat) + '&lng=' + encodeURIComponent(latlng.lng))
            .then(function (response) { return response.json(); })
            .then(function (result) {
                if (!input || !result) return;
                if (result.ok && (result.short_name || result.address)) {
                    input.dataset.suppressSuggestions = 'true';
                    input.value = result.short_name || result.address;
                    input.dispatchEvent(new Event('change', { bubbles: true }));
                }
            })
            .catch(function () {
                // Client-side fallback to Nominatim
                fetch('https://nominatim.openstreetmap.org/reverse?format=json&lat=' + encodeURIComponent(latlng.lat) + '&lon=' + encodeURIComponent(latlng.lng))
                    .then(function (response) { return response.json(); })
                    .then(function (result) {
                        if (!input || !result) return;
                        if (result.display_name) {
                            input.dataset.suppressSuggestions = 'true';
                            input.value = result.display_name;
                            input.dispatchEvent(new Event('change', { bubbles: true }));
                        }
                    })
                    .catch(function () {
                        if (input && input.value.trim() === '') {
                            input.value = latlng.lat.toFixed(5) + ', ' + latlng.lng.toFixed(5);
                        }
                    });
            });
    }

    function fetchRoute(start, end) {
        var fallback = function () {
            return {
                latlngs: [start, end],
                distanceKm: haversineDistance(start, end)
            };
        };

        var url = 'https://router.project-osrm.org/route/v1/driving/'
            + start.lng + ',' + start.lat + ';'
            + end.lng + ',' + end.lat
            + '?overview=full&geometries=geojson';

        return fetch(url)
            .then(function (response) { return response.json(); })
            .then(function (data) {
                if (!data.routes || !data.routes.length) return fallback();
                return {
                    latlngs: data.routes[0].geometry.coordinates.map(function (coord) {
                        return L.latLng(coord[1], coord[0]);
                    }),
                    distanceKm: data.routes[0].distance / 1000
                };
            })
            .catch(fallback);
    }

    function haversineDistance(start, end) {
        var radius = 6371;
        var dLat = toRadians(end.lat - start.lat);
        var dLng = toRadians(end.lng - start.lng);
        var a = Math.sin(dLat / 2) * Math.sin(dLat / 2)
            + Math.cos(toRadians(start.lat)) * Math.cos(toRadians(end.lat))
            * Math.sin(dLng / 2) * Math.sin(dLng / 2);
        var c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
        return radius * c;
    }

    function toRadians(value) {
        return value * Math.PI / 180;
    }

    // Expose on window for SPA and instant_nav component rehydration
    window.initRideMapPickers = initRideMapPickers;
    window.initMapPicker = initRideMapPickers;
    window.initRideDetailMaps = initRideDetailMaps;
})();
