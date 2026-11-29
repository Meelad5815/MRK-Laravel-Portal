# MRK Quran Murajaah – speech recognition notes

The Quran Murajaah page uses the browser Web Speech API (`SpeechRecognition` / `webkitSpeechRecognition`) when supported. It does not bundle sherpa-onnx, a downloaded ONNX model, a local WebAssembly recognizer, or an offline audio-recognition cache.

The browser/provider-managed recognition service may transmit audio to and process it through the browser's speech service provider. Do not describe this feature as offline, on-device, or guaranteed not to send audio to a server. Users need a compatible browser, internet access, HTTPS, and microphone permission. Recognition availability and audio handling depend on the browser and provider.

Arabic (`ar-SA`), Urdu (`ur-PK`), and English (`en-US`) are available as transcription languages. Automatic word comparison against Quranic Arabic text is only enabled for Arabic recognition; Urdu and English are transcript-only because their scripts/languages cannot be compared directly with the selected Arabic verse text.

Transcript matching is an assistive aid only. It does not verify tajweed, makharij, waqf/ibtida, or recitation correctness. Verify every result with a qualified teacher and the Mushaf.
