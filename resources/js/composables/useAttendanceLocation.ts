import { computed, ref } from 'vue'
import {
    calculateDistanceMeters,
    DEFAULT_ATTENDANCE_LOCATION,
    getCurrentCoordinates,
    type Coordinates,
    type TargetLocation,
} from '@/libs/geolocation'

export function useAttendanceLocation() {
    const targetLocation = ref<TargetLocation>({ ...DEFAULT_ATTENDANCE_LOCATION })
    const currentCoords = ref<Coordinates | null>(null)
    const checkingLocation = ref(false)
    const locationError = ref('')

    const distanceMeters = computed<number | null>(() => {
        if (!currentCoords.value) return null
        return calculateDistanceMeters(
            currentCoords.value.latitude,
            currentCoords.value.longitude,
            targetLocation.value.latitude,
            targetLocation.value.longitude
        )
    })

    const roundedDistanceMeters = computed<number | null>(() =>
        distanceMeters.value === null ? null : Math.round(distanceMeters.value)
    )

    const isWithinRadius = computed<boolean>(
        () =>
            distanceMeters.value !== null &&
            distanceMeters.value <= targetLocation.value.max_radius_meters
    )

    function setTargetLocation(target?: Partial<TargetLocation> | null) {
        if (!target) return
        targetLocation.value = {
            latitude: Number(target.latitude ?? DEFAULT_ATTENDANCE_LOCATION.latitude),
            longitude: Number(target.longitude ?? DEFAULT_ATTENDANCE_LOCATION.longitude),
            max_radius_meters: Number(
                target.max_radius_meters ?? DEFAULT_ATTENDANCE_LOCATION.max_radius_meters
            ),
        }
    }

    async function refreshLocation(maximumAge = 0): Promise<Coordinates | null> {
        checkingLocation.value = true
        locationError.value = ''
        try {
            const coords = await getCurrentCoordinates(maximumAge)
            currentCoords.value = coords
            return coords
        } catch (err: any) {
            currentCoords.value = null
            locationError.value = err?.message ?? 'Gagal mendeteksi lokasi perangkat.'
            return null
        } finally {
            checkingLocation.value = false
        }
    }

    async function ensureValidLocation(): Promise<Coordinates | null> {
        const coords = await refreshLocation(5000)
        if (!coords) {
            return null
        }

        const distance = calculateDistanceMeters(
            coords.latitude,
            coords.longitude,
            targetLocation.value.latitude,
            targetLocation.value.longitude
        )

        if (distance > targetLocation.value.max_radius_meters) {
            const rounded = Math.round(distance)
            const maxRadius = Math.round(targetLocation.value.max_radius_meters)
            locationError.value = `Anda berada di luar area absensi (jarak sekitar ${rounded} meter, maksimal ${maxRadius} meter).`
            return null
        }

        return coords
    }

    return {
        targetLocation,
        currentCoords,
        checkingLocation,
        locationError,
        distanceMeters,
        roundedDistanceMeters,
        isWithinRadius,
        setTargetLocation,
        refreshLocation,
        ensureValidLocation,
    }
}
