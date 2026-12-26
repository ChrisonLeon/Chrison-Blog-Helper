"""Synthetic, CRC-valid RGB PNGs for actual image decoding regression tests."""
import struct
import zlib

def fixture_png(width=640, height=400, variation=0):
    def chunk(kind, data):
        return struct.pack(">I", len(data)) + kind + data + struct.pack(">I", zlib.crc32(kind + data) & 0xffffffff)
    # Geometric coloured test bands make the two uploaded files visually distinguishable.
    rows = []
    palette = [(32, 125, 106), (102, 169, 158), (221, 235, 229), (25, 49, 44)] if variation == 0 else [
        (63, 104, 163), (149, 183, 219), (231, 239, 248), (34, 47, 88)]
    for y in range(height):
        row = bytearray(b"\x00")
        for x in range(width):
            color = palette[((x * 4 // width) + (y * 4 // height)) % 4]
            row.extend(color)
        rows.append(row)
    return (b"\x89PNG\r\n\x1a\n" + chunk(b"IHDR", struct.pack(">IIBBBBB", width, height, 8, 2, 0, 0, 0))
            + chunk(b"IDAT", zlib.compress(b"".join(rows))) + chunk(b"IEND", b""))

def jpeg_size(data):
    assert data[:2] == b"\xff\xd8", "Not a JPEG"
    p = 2
    while p + 4 <= len(data):
        assert data[p] == 0xff
        while p < len(data) and data[p] == 0xff:
            p += 1
        marker = data[p]; p += 1
        if marker in (0xd8, 0xd9):
            continue
        n = struct.unpack(">H", data[p:p+2])[0]
        if marker in (0xc0, 0xc1, 0xc2):
            return struct.unpack(">HH", data[p+3:p+7])[::-1]
        p += n
    raise AssertionError("JPEG size header missing")

def check_thumbnail(opener, admin_url, original_url, expected_size):
    """HTTP auth, actual JPEG dimensions, and path restrictions."""
    import urllib.request
    import urllib.parse
    import urllib.error
    relative = "/".join(urllib.parse.urlsplit(original_url).path.split("/")[-2:])
    thumb = admin_url + "?" + urllib.parse.urlencode({"image_thumb": relative})
    try:
        urllib.request.urlopen(thumb, timeout=10)
        raise AssertionError("Unauthenticated thumbnail succeeded")
    except urllib.error.HTTPError as e:
        assert e.code == 403, e.code
    with opener.open(thumb, timeout=10) as res:
        data = res.read()
        assert res.headers.get_content_type() == "image/jpeg"
        assert res.headers.get("X-Content-Type-Options") == "nosniff"
        assert "no-store" in res.headers.get("Cache-Control", "")
    assert jpeg_size(data) == expected_size, jpeg_size(data)
    for invalid in ("../../cbh-config.php", "202613/0000000000000000.png", "202601/no.php",
                    "202601/0000000000000000.png", relative + "/..", "file:///etc/passwd"):
        attempt = admin_url + "?" + urllib.parse.urlencode({"image_thumb": invalid})
        try:
            opener.open(attempt, timeout=10)
            raise AssertionError("Invalid thumbnail path accepted: " + invalid)
        except urllib.error.HTTPError as e:
            assert e.code == 404, (invalid, e.code)
    return thumb
