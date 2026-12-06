document.addEventListener('alpine:init', () => {
    Alpine.data('JourneyForm', () => ({
        swap() {
            const { from, to } = this.$root.elements;
            const fromValue = from.value;

            $(from).val(to.value).trigger('change');
            $(to).val(fromValue).trigger('change');
        },
    }));
});

document.addEventListener('alpine:init', () => {
    Alpine.data('JourneyResults', () => {
        // Leaflet objects stay outside Alpine's reactive state, which would wrap them in proxies
        let map, layer, opener;

        return {
            open: false,
            title: '',

            show(index, title) {
                opener = document.activeElement;
                this.title = title;
                this.open = true;
                document.body.classList.add('modal-open');

                // Leaflet needs the modal visible to measure the map
                this.$nextTick(() => {
                    this.$refs.close.focus();
                    this.createMap();
                    map.invalidateSize();
                    this.draw(PageData.journeys[index]);
                });
            },

            close() {
                if (!this.open) return;

                this.open = false;
                document.body.classList.remove('modal-open');
                opener?.focus();
            },

            createMap() {
                if (map) return;

                map = L.map(this.$refs.map);
                L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                    maxZoom: 19,
                    attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
                }).addTo(map);
                layer = L.layerGroup().addTo(map);
            },

            draw(legs) {
                const points = [];

                layer.clearLayers();

                legs.forEach((leg) => {
                    const latLngs = leg.stations.map((station) => [station.lat, station.lon]);

                    L.polyline(latLngs, { color: leg.color, weight: leg.walk ? 3 : 6, dashArray: leg.walk ? '4 8' : null }).addTo(layer);

                    leg.stations.forEach((station, i) => {
                        L.circleMarker(latLngs[i], { radius: 4, color: leg.color, weight: 2, fillColor: '#fff', fillOpacity: 1 })
                            .bindTooltip(station.name)
                            .addTo(layer);
                    });

                    points.push(...latLngs);
                });

                const first = legs[0].stations[0];
                const last = legs.at(-1).stations.at(-1);

                [first, last].forEach((station) => {
                    L.circleMarker([station.lat, station.lon], { radius: 8, color: '#212529', weight: 3, fillColor: '#fff', fillOpacity: 1 })
                        .bindTooltip(station.name, { permanent: true, direction: 'top', offset: [0, -8] })
                        .addTo(layer);
                });

                map.fitBounds(points, { padding: [32, 32] });
            },
        };
    });
});
