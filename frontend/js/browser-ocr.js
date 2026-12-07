/* Pinned, self-hosted OCR. Document pixels and detected text stay in this browser. */
(() => {
  "use strict";
  const root = "/DriveEase/frontend/vendor/tesseract/";
  let library;
  function loadLibrary() {
    if (window.Tesseract?.createWorker) return Promise.resolve(window.Tesseract);
    if (!library)
      library = new Promise((resolve, reject) => {
        const script = document.createElement("script");
        script.src = root + "tesseract.min.js?v=7.0.0";
        script.async = true;
        script.onload = () =>
          window.Tesseract?.createWorker
            ? resolve(window.Tesseract)
            : reject(Error("The OCR engine could not load."));
        script.onerror = () => {
          script.remove();
          library = null;
          reject(Error("OCR could not load. Check your connection and try again."));
        };
        document.head.append(script);
      });
    return library;
  }
  async function recognize(blob, { signal, onProgress = () => {} } = {}) {
    if (!window.WebAssembly || !window.Worker)
      throw Error(
        "This browser does not support OCR. Try a current Chrome, Edge, Firefox or Safari browser.",
      );
    if (!["image/jpeg", "image/png", "image/webp"].includes(blob.type))
      throw Error("OCR supports JPG, PNG and WEBP images. Review PDFs manually.");
    if (!blob.size || blob.size > 5 * 1024 * 1024) throw Error("OCR images must be 5 MB or less.");
    let worker,
      stopped = false,
      timer,
      abort;
    const cancelled = () => new DOMException("Text reading cancelled.", "AbortError");
    if (signal?.aborted) throw cancelled();
    const stop = new Promise((_, reject) => {
      abort = () => {
        stopped = true;
        reject(cancelled());
      };
      signal?.addEventListener("abort", abort, { once: true });
      timer = setTimeout(() => {
        stopped = true;
        reject(Error("Text reading took too long. Try a smaller, clearer image."));
      }, 150000);
    });
    const task = (async () => {
      const engine = await loadLibrary();
      if (stopped) throw cancelled();
      const bitmap = await createImageBitmap(blob);
      const valid =
        bitmap.width <= 10000 && bitmap.height <= 10000 && bitmap.width * bitmap.height <= 20000000;
      bitmap.close();
      if (!valid)
        throw Error("OCR images must be at most 20 megapixels and 10,000 pixels per side.");
      worker = await engine.createWorker("eng", 1, {
        workerPath: root + "worker.min.js",
        corePath: root + "core",
        langPath: root + "lang",
        workerBlobURL: false,
        gzip: true,
        cacheMethod: "none",
        logger: (message) => {
          if (stopped) return;
          const labels = {
            "loading tesseract core": "Loading text reader",
            "initializing tesseract": "Preparing text reader",
            "loading language traineddata": "Loading English text reader",
            "initializing api": "Preparing text recognition",
            "recognizing text": "Reading text",
          };
          const label = labels[message.status];
          if (label)
            onProgress(
              label +
                (message.status === "recognizing text"
                  ? " (" + Math.round((message.progress || 0) * 100) + "%)"
                  : "…"),
            );
        },
      });
      if (stopped) {
        await worker.terminate();
        worker = null;
        throw cancelled();
      }
      const result = await worker.recognize(blob);
      return {
        text: String(result.data.text || "")
          .trim()
          .slice(0, 12000),
        confidence: Number(result.data.confidence) || 0,
        message: "Suggested text only. Compare every field with the original document.",
      };
    })();
    try {
      return await Promise.race([task, stop]);
    } finally {
      stopped = true;
      clearTimeout(timer);
      signal?.removeEventListener("abort", abort);
      if (worker) await worker.terminate().catch(() => {});
    }
  }
  async function readDocument(url, { signal } = {}) {
    const controller = new AbortController();
    let timeout = false;
    const abort = () => controller.abort();
    signal?.addEventListener("abort", abort, { once: true });
    if (signal?.aborted) abort();
    const timer = setTimeout(() => {
      timeout = true;
      controller.abort();
    }, 20000);
    try {
      const response = await fetch(url, {
        credentials: "same-origin",
        cache: "no-store",
        signal: controller.signal,
      });
      if (!response.ok)
        throw Error(
          response.status === 401
            ? "Your session expired. Sign in again."
            : "The document could not be opened. Refresh the list and try again.",
        );
      return await response.blob();
    } catch (e) {
      if (timeout) throw Error("The document took too long to load. Please try again.");
      throw e;
    } finally {
      clearTimeout(timer);
      signal?.removeEventListener("abort", abort);
    }
  }
  window.DriveEaseOCR = { recognize, readDocument };
})();
