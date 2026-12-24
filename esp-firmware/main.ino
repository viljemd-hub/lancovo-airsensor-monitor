/*
  Lancovo AirSensor - rele krmilnik (sirena + drugi izhodi)
  ESP8266 + 3.3V rele modul(i)

  Sprejme POST /relay z JSON telesom:
    {"output":"siren","state":"on","key":"..."}

  Namenoma POST, ne GET - da se ukaz ne sprozi po nesreci (predogled URL-ja,
  proxy/access logi, crawlerji ipd.). Vec izhodov je podprtih preko
  poljubnega imena v "output" - za nov rele samo dodaj vrstico v OUTPUTS.

  Konfiguracija (WiFi SSID/geslo + skupni kljuc) preko WiFiManager captive
  portala, obstojna v LittleFS (/config.json) - isti vzorec kot pri
  access-control in power-watchdog projektih (glej njune firmware/src/main.cpp
  za referenco, ce je kaj nejasno).

  STANJE: referencni sketch, SE NI flashan/ozicen na pravo strojno opremo.
  Pred prvim priklopom na pravo sireno preveri na mizi (LED namesto releja).
*/

#include <ESP8266WiFi.h>
#include <ESP8266WebServer.h>
#include <WiFiManager.h>
#include <LittleFS.h>
#include <ArduinoJson.h>

// --- Poimenovani izhodi: ime -> GPIO pin ---
// Dodaj novo vrstico za vsak dodaten rele (npr. {"luc", D2}).
struct OutputDef { const char* name; uint8_t pin; };
OutputDef OUTPUTS[] = {
    { "siren", D1 },
};
const size_t OUTPUTS_COUNT = sizeof(OUTPUTS) / sizeof(OUTPUTS[0]);

// Vecina cenenih rele modulov je active-LOW - prilagodi, ce tvoj ni.
#define RELAY_ACTIVE_LOW true

ESP8266WebServer server(80);
String sharedKey = "";

void applyOutput(const char* name, bool on) {
    for (size_t i = 0; i < OUTPUTS_COUNT; i++) {
        if (strcmp(OUTPUTS[i].name, name) == 0) {
            bool level = RELAY_ACTIVE_LOW ? !on : on;
            digitalWrite(OUTPUTS[i].pin, level ? HIGH : LOW);
        }
    }
}

bool outputExists(const char* name) {
    for (size_t i = 0; i < OUTPUTS_COUNT; i++) {
        if (strcmp(OUTPUTS[i].name, name) == 0) return true;
    }
    return false;
}

void loadConfig() {
    if (!LittleFS.begin()) {
        LittleFS.format();
        LittleFS.begin();
    }
    if (LittleFS.exists("/config.json")) {
        File f = LittleFS.open("/config.json", "r");
        StaticJsonDocument<256> doc;
        deserializeJson(doc, f);
        sharedKey = doc["key"] | "";
        f.close();
    }
}

void saveConfig() {
    StaticJsonDocument<256> doc;
    doc["key"] = sharedKey;
    File f = LittleFS.open("/config.json", "w");
    serializeJson(doc, f);
    f.close();
}

void handleRelay() {
    if (server.method() != HTTP_POST) {
        server.send(405, "application/json", "{\"error\":\"samo POST\"}");
        return;
    }
    StaticJsonDocument<256> doc;
    DeserializationError err = deserializeJson(doc, server.arg("plain"));
    if (err) {
        server.send(400, "application/json", "{\"error\":\"neveljaven JSON\"}");
        return;
    }

    const char* key = doc["key"] | "";
    if (sharedKey.length() == 0 || sharedKey != String(key)) {
        server.send(401, "application/json", "{\"error\":\"napacen kljuc\"}");
        return;
    }

    const char* output = doc["output"] | "";
    const char* state = doc["state"] | "";
    if (!outputExists(output)) {
        server.send(404, "application/json", "{\"error\":\"neznan izhod\"}");
        return;
    }

    bool on = (strcmp(state, "on") == 0);
    applyOutput(output, on);
    server.send(200, "application/json", "{\"ok\":true}");
}

void handleStatus() {
    StaticJsonDocument<256> doc;
    JsonArray arr = doc.createNestedArray("outputs");
    for (size_t i = 0; i < OUTPUTS_COUNT; i++) {
        arr.add(OUTPUTS[i].name);
    }
    String out;
    serializeJson(doc, out);
    server.send(200, "application/json", out);
}

void setup() {
    Serial.begin(115200);
    loadConfig();

    for (size_t i = 0; i < OUTPUTS_COUNT; i++) {
        pinMode(OUTPUTS[i].pin, OUTPUT);
        applyOutput(OUTPUTS[i].name, false); // vse izhode ob zagonu izklopi
    }

    WiFiManager wm;
    WiFiManagerParameter keyParam("key", "Skupni kljuc (ujemati se mora z admin pultom)", sharedKey.c_str(), 64);
    wm.addParameter(&keyParam);
    wm.autoConnect("Lancovo-Rele-Setup", "nastavitev");

    sharedKey = keyParam.getValue();
    saveConfig();

    server.on("/relay", handleRelay);
    server.on("/status", HTTP_GET, handleStatus);
    server.begin();
}

void loop() {
    server.handleClient();
}
