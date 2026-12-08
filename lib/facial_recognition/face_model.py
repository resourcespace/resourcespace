import cv2


def create_lbph_model(*parameters):
    """Create the LBPH recogniser using the installed OpenCV Python bindings."""
    module = getattr(cv2, "face", None)
    for owner, name in ((module, "LBPHFaceRecognizer_create"),
                        (module, "createLBPHFaceRecognizer"),
                        (cv2, "createLBPHFaceRecognizer")):
        factory = getattr(owner, name, None)
        if factory is not None:
            return factory(*parameters)
    raise RuntimeError("OpenCV with the face module is required for LBPH recognition")
