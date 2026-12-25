// A receiver for Hooks. HOOKS_KEY is the key you saw once when you added the address.
package main

import (
	"crypto/hmac"
	"crypto/sha256"
	"encoding/hex"
	"encoding/json"
	"io"
	"log"
	"net/http"
	"os"
	"strconv"
	"strings"
	"time"
)

var key = []byte(os.Getenv("HOOKS_KEY"))

func fits(sent string, body []byte, header string) bool {
	seconds, err := strconv.ParseInt(sent, 10, 64)
	if err != nil || time.Since(time.Unix(seconds, 0)).Abs() > 5*time.Minute {
		return false
	}
	mac := hmac.New(sha256.New, key)
	mac.Write([]byte(sent + "."))
	mac.Write(body)
	ours := "sha256=" + hex.EncodeToString(mac.Sum(nil))
	for _, theirs := range strings.Split(header, ",") {
		if hmac.Equal([]byte(ours), []byte(strings.TrimSpace(theirs))) {
			return true
		}
	}
	return false
}

func main() {
	if len(key) == 0 {
		log.Fatal("HOOKS_KEY is missing")
	}
	http.HandleFunc("/", func(w http.ResponseWriter, r *http.Request) {
		body, err := io.ReadAll(http.MaxBytesReader(w, r.Body, 1<<20))
		if err != nil || !fits(r.Header.Get("X-Hooks-Time"), body, r.Header.Get("X-Hooks-Signature")) {
			w.WriteHeader(http.StatusUnauthorized)
			return
		}
		var message struct{ ID, Kind string }
		if json.Unmarshal(body, &message) != nil {
			w.WriteHeader(http.StatusBadRequest)
			return
		}
		// Remember message.ID for a day and stop here when you know it already: a message can come twice.
		log.Println(message.ID, message.Kind)
		w.WriteHeader(http.StatusNoContent)
	})
	log.Fatal(http.ListenAndServe(":8080", nil))
}
