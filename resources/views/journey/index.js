document.addEventListener('alpine:init', () => {
    Alpine.data('JourneyForm', () => ({
        // Line ids of the station picked in each field, for its line icons
        lines: { from: [], to: [] },
        searching: false,

        init() {
            // Back/forward restores the page from cache mid-search, so clear the busy state there
            window.addEventListener('pageshow', (event) => event.persisted && this.done());

            ['from', 'to'].forEach((name) => {
                const select = this.$root.elements[name];
                const update = () => (this.lines[name] = PageData.stationLines[select.value] || []);

                update();
                // select2 fires jQuery events, which Alpine's x-on doesn't see
                $(select).on('change', update);
            });
        },

        // The search is a full page load, which can take seconds on a cold server: show it's working
        search() {
            this.searching = true;
            document.body.classList.add('is-searching');
        },

        done() {
            this.searching = false;
            document.body.classList.remove('is-searching');
        },

        swap() {
            const { from, to } = this.$root.elements;
            const fromValue = from.value;

            $(from).val(to.value).trigger('change');
            $(to).val(fromValue).trigger('change');
        },
    }));

    Alpine.data('JourneyResults', () => {
        // Leaflet objects stay outside Alpine's reactive state, which would wrap them in proxies
        let map, layer;

        return {
            selected: 0,
            open: false,
            mapLoading: false,
            tabsLeft: false,
            tabsRight: false,

            init() {
                map = L.map(this.$refs.map);
                L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                    maxZoom: 19,
                    attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
                })
                    // Leaflet fires "load" once every visible tile has arrived (or failed), so the spinner can't get stuck
                    .on('loading', () => (this.mapLoading = true))
                    .on('load', () => (this.mapLoading = false))
                    .addTo(map);
                layer = L.featureGroup().addTo(map);

                // Refit when the window resizes, e.g. a tablet turned to landscape shows the map beside the results
                window.addEventListener('resize', () => {
                    this.resize();
                    this.updateTabs();
                });
                this.$nextTick(() => {
                    this.draw();
                    this.updateTabs();
                });
            },

            // Whether the phone's route tabs have more to swipe to on each side (1px slack for rounding)
            updateTabs() {
                const tabs = this.$refs.tabs;

                this.tabsLeft = tabs.scrollLeft > 1;
                this.tabsRight = tabs.scrollLeft + tabs.clientWidth < tabs.scrollWidth - 1;
            },

            scrollTabs(direction) {
                const tabs = this.$refs.tabs;

                const instant = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

                tabs.scrollBy({ left: direction * tabs.clientWidth * 0.8, behavior: instant ? 'auto' : 'smooth' });
            },

            select(index) {
                this.selected = index;
                this.draw();
            },

            openMap() {
                this.open = true;
                document.body.classList.add('modal-open');
                this.$nextTick(() => this.resize());
            },

            close() {
                if (!this.open) return;

                this.open = false;
                document.body.classList.remove('modal-open');
                this.$nextTick(() => this.resize());
            },

            resize() {
                map.invalidateSize();
                this.draw();
            },

            draw() {
                // A hidden map (closed on a phone) has no size to fit the route into
                if (!this.$refs.map.offsetWidth) return;

                const legs = PageData.journeys[this.selected];

                layer.clearLayers();

                legs.forEach((leg) => {
                    const latLngs = leg.stations.map((station) => [station.lat, station.lon]);

                    L.polyline(latLngs, { color: leg.color, weight: leg.walk ? 3 : 6, dashArray: leg.walk ? '4 8' : null }).addTo(layer);

                    leg.stations.forEach((station, i) => {
                        L.circleMarker(latLngs[i], { radius: 4, color: leg.color, weight: 2, fillColor: '#fff', fillOpacity: 1 })
                            .bindTooltip(station.name)
                            .addTo(layer);
                    });
                });

                const first = legs[0].stations[0];
                const last = legs.at(-1).stations.at(-1);

                [first, last].forEach((station) => {
                    L.circleMarker([station.lat, station.lon], { radius: 8, color: '#0F172A', weight: 3, fillColor: '#fff', fillOpacity: 1 })
                        .bindTooltip(station.name, { permanent: true, direction: 'top', offset: [0, -8] })
                        .addTo(layer);
                });

                map.fitBounds(layer.getBounds(), { padding: [32, 32] });
            },
        };
    });
});
