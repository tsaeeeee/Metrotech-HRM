import unittest

from metrotech.attendance.geofence import evaluate, distance_meters


class GeofenceTests(unittest.TestCase):
    def test_same_location_passes(self):
        result = evaluate(-6.2, 106.8, -6.2, 106.8, 150, 10)
        self.assertEqual(result.status, "allowed")

    def test_far_location_fails(self):
        result = evaluate(-6.2, 106.8, -6.23, 106.8, 150, 10)
        self.assertEqual(result.status, "outside")

    def test_uncertain_location_retries(self):
        result = evaluate(-6.2, 106.8, -6.2, 106.8, 150, 50)
        self.assertEqual(result.status, "retry")

    def test_infinite_radius_is_invalid(self):
        with self.assertRaises(ValueError):
            evaluate(-6.2, 106.8, -6.21, 106.8, float("inf"), 8)

    def test_invalid_coordinates(self):
        with self.assertRaises(ValueError):
            distance_meters(91, 106, -6, 106)


if __name__ == "__main__":
    unittest.main()
