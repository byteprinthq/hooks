# names.py: a name service in front of the usual one. For names with "silent" in them it never answers, as that of a customer whose service is dead.
# turn.example.net leads outside for the first two questions (one for each kind of address) and inside from then on; mixed.example.net to both at once.
import socket, sys, threading

outside, inside = sys.argv[1], '10.0.0.7'
turned = 0

usual = [line.split()[1] for line in open('/etc/resolv.conf') if line.startswith('nameserver')][0]
door = socket.socket(socket.AF_INET, socket.SOCK_DGRAM)
door.bind(('0.0.0.0', 53))


def pass_on(said, who):
    with socket.socket(socket.AF_INET, socket.SOCK_DGRAM) as line:
        line.settimeout(5)
        line.sendto(said, (usual, 53))
        try:
            door.sendto(line.recv(4096), who)
        except OSError:
            pass


def answer(said, *ips):
    body = said[12:]
    end = body.index(0) + 5
    if body[end - 3] != 1:
        ips = ()
    lines = b''.join(b'\xc0\x0c\x00\x01\x00\x01\x00\x00\x00\x00\x00\x04' + socket.inet_aton(ip) for ip in ips)
    return said[:2] + b'\x81\x80\x00\x01' + len(ips).to_bytes(2, 'big') + b'\x00\x00\x00\x00' + body[:end] + lines


while True:
    said, who = door.recvfrom(4096)
    if b'\x04turn\x07example' in said.lower():
        turned += 1
        door.sendto(answer(said, outside if turned <= 2 else inside), who)
    elif b'\x05mixed\x07example' in said.lower():
        door.sendto(answer(said, outside, inside), who)
    elif b'silent' not in said.lower():
        threading.Thread(target=pass_on, args=(said, who), daemon=True).start()
