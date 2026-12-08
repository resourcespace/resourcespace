import os, sys, cv2, json
from face_model import create_lbph_model

if 3 > len(sys.argv):
    print('Try running: faceRecognizer.py <path/to/lbph_model.xml> <path/to/image.ext>', file = sys.stderr)
    sys.exit(1)

# Init
LBPH_MODEL_PATH = sys.argv[1]
IMAGE_PATH      = sys.argv[2]

if not os.path.isfile(LBPH_MODEL_PATH):
    print("No model state file '{}'".format(LBPH_MODEL_PATH), file = sys.stderr)
    sys.exit(1)

if not os.path.isfile(IMAGE_PATH):
    print("No test data file at '{}'".format(IMAGE_PATH), file = sys.stderr)
    sys.exit(1)

model = create_lbph_model()
if hasattr(model, "read"):
    model.read(LBPH_MODEL_PATH)
else:
    model.load(LBPH_MODEL_PATH)

testImage = cv2.imread(IMAGE_PATH, 0)

if testImage is None:
    print("Error: Could not read '{}'".format(IMAGE_PATH), file = sys.stderr)
    sys.exit(1)

predictedData = model.predict(testImage)

print(json.dumps(predictedData))
